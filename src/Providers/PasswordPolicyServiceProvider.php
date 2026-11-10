<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Providers;

use Capell\Admin\Contracts\Bridges\UserResourceBridge;
use Capell\Admin\Contracts\Extenders\AdminPanelExtender;
use Capell\Admin\Data\AdminSurfaceContributionData;
use Capell\Admin\Data\Extensions\ExtensionManagementSurfaceData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Support\Bridges\AdminBridgeRegistrar;
use Capell\Admin\Support\CapellAdminManager;
use Capell\Core\Contracts\Security\SecurityInventoryContributor;
use Capell\Core\Contracts\Security\SecurityWeaknessCheck;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Core\Support\Settings\SettingsGroupMetadata;
use Capell\PasswordPolicy\Bridges\PasswordPolicyAdminBridge;
use Capell\PasswordPolicy\Console\Commands\ExpireStalePasswordsCommand;
use Capell\PasswordPolicy\Console\Commands\PasswordPolicyDoctorCommand;
use Capell\PasswordPolicy\Console\Commands\PrunePasswordHistoryCommand;
use Capell\PasswordPolicy\Console\Commands\RequirePasswordChangeCommand;
use Capell\PasswordPolicy\Console\Commands\SendExpiryWarningsCommand;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyPanelExtender;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyUserResourceBridge;
use Capell\PasswordPolicy\Filament\Pages\ForcedPasswordChangePage;
use Capell\PasswordPolicy\Filament\Pages\PasswordPolicySettingsPage;
use Capell\PasswordPolicy\Filament\Settings\PasswordPolicySettingsSchema;
use Capell\PasswordPolicy\Security\CompromisedPasswordChecksDisabledCheck;
use Capell\PasswordPolicy\Security\PasswordPolicySecurityInventoryContributor;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Filament\Support\Icons\Heroicon;
use Override;
use Spatie\LaravelPackageTools\Package;
use Throwable;

final class PasswordPolicyServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-password-policy';

    public static string $packageName = 'capell-app/password-policy';

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile()
            ->hasViews(self::$name)
            ->hasTranslations()
            ->hasCommands([
                ExpireStalePasswordsCommand::class,
                PasswordPolicyDoctorCommand::class,
                PrunePasswordHistoryCommand::class,
                RequirePasswordChangeCommand::class,
                SendExpiryWarningsCommand::class,
            ])
            ->hasMigrations([
                '2026_05_10_190863_01_add_password_policy_columns_to_users_table',
                '2026_05_10_190863_02_create_password_policy_password_histories_table',
                '2026_07_08_000001_add_password_policy_notification_timestamps_to_users_table',
            ]);
    }

    #[Override]
    public function registeringPackage(): void
    {
        parent::registeringPackage();

        // Filament snapshots middleware and page routes when it builds the panel.
        // Keep enforcement ready for installation in a retained application;
        // the middleware and hidden page check availability on each request.
        if (! $this->hasPanelExtender()) {
            $this->app->tag(PasswordPolicyPanelExtender::class, AdminPanelExtender::TAG);
            $this->app->instance(AdminPanelExtender::TAG . ':' . PasswordPolicyPanelExtender::class, true);
        }
    }

    #[Override]
    protected function bootInstalledRuntime(): void
    {
        $this->app->tag([PasswordPolicySecurityInventoryContributor::class], SecurityInventoryContributor::TAG);
        $this->app->tag([CompromisedPasswordChecksDisabledCheck::class], SecurityWeaknessCheck::TAG);

        $this
            ->registerSettingsWhenRegistryIsReady()
            ->registerConfigSettings()
            ->registerAdminSurface();
    }

    private function registerSettingsWhenRegistryIsReady(): self
    {
        $this->surface()->settingsClass('password_policy', PasswordPolicySettings::class);
        $this->surface()->settingsSchema('password_policy', PasswordPolicySettingsSchema::class);

        $this->surface()->settingsMetadata(new SettingsGroupMetadata(
            group: 'password_policy',
            label: 'capell-password-policy::settings.title',
            icon: Heroicon::OutlinedKey,
            navigationGroup: 'capell-admin::navigation.group_system',
            navigationSort: 93,
            packageName: self::$packageName,
        ));

        return $this;
    }

    private function registerAdminSurface(): self
    {
        if ($this->supportsAdminBridges()) {
            CapellAdmin::registerAdminBridge(self::$packageName, PasswordPolicyAdminBridge::class);
            CapellAdmin::bootAdminBridges(self::$packageName);

            return $this;
        }

        $this->registerPasswordPolicySettingsExtensionPage();

        CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::page(PasswordPolicySettingsPage::class));
        CapellAdmin::contributeToAdminSurface(AdminSurfaceContributionData::page(ForcedPasswordChangePage::class));

        if (! $this->hasPanelExtender()) {
            $this->app->tag(PasswordPolicyPanelExtender::class, AdminPanelExtender::TAG);
            $this->app->instance(AdminPanelExtender::TAG . ':' . PasswordPolicyPanelExtender::class, true);
        }

        if (interface_exists(UserResourceBridge::class) && ! $this->hasUserResourceBridge()) {
            $this->app->scoped(PasswordPolicyUserResourceBridge::class);
            $this->app->tag(PasswordPolicyUserResourceBridge::class, UserResourceBridge::TAG);
            $this->app->instance(UserResourceBridge::TAG . ':' . PasswordPolicyUserResourceBridge::class, true);
        }

        return $this;
    }

    private function hasUserResourceBridge(): bool
    {
        return $this->app->bound(UserResourceBridge::TAG . ':' . PasswordPolicyUserResourceBridge::class);
    }

    private function hasPanelExtender(): bool
    {
        return $this->app->bound(AdminPanelExtender::TAG . ':' . PasswordPolicyPanelExtender::class);
    }

    private function registerPasswordPolicySettingsExtensionPage(): self
    {
        $surface = ExtensionManagementSurfaceData::settings(
            packageName: self::$packageName,
            label: 'capell-password-policy::settings.title',
            settingsGroup: 'password_policy',
            icon: Heroicon::OutlinedKey,
        );

        try {
            CapellAdmin::registerExtensionManagementSurface($surface);
        } catch (Throwable) {
        }

        if (class_exists(CapellAdminManager::class)) {
            $registerAdminSurface = static function (object $capellAdminManager) use ($surface): void {
                if (! method_exists($capellAdminManager, 'registerExtensionManagementSurface')) {
                    return;
                }

                $capellAdminManager->registerExtensionManagementSurface($surface);
            };

            $this->callAfterResolving(CapellAdminManager::class, $registerAdminSurface);
        }

        return $this;
    }

    private function supportsAdminBridges(): bool
    {
        try {
            $admin = CapellAdmin::getFacadeRoot();
        } catch (Throwable) {
            return false;
        }

        return is_object($admin)
            && method_exists($admin, 'registerAdminBridge')
            && method_exists($admin, 'bootAdminBridges')
            && class_exists(PasswordPolicyAdminBridge::class)
            && class_exists(AdminBridgeRegistrar::class);
    }

    private function registerConfigSettings(): self
    {
        $settings = config('settings.settings', []);

        if (! in_array(PasswordPolicySettings::class, $settings, true)) {
            $settings[] = PasswordPolicySettings::class;
        }

        config(['settings.settings' => $settings]);

        return $this;
    }
}
