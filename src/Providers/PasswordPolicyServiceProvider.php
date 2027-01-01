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
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\Core\Support\Settings\SettingsGroupMetadata;
use Capell\PasswordPolicy\Actions\RecordPasswordResetAction;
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
use Capell\PasswordPolicy\Rules\PasswordPolicyRule;
use Capell\PasswordPolicy\Security\CompromisedPasswordChecksDisabledCheck;
use Capell\PasswordPolicy\Security\PasswordPolicySecurityInventoryContributor;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Capell\PasswordPolicy\Support\PasswordPolicySettingsResolver;
use Capell\PasswordPolicy\Support\Privacy\PasswordPolicyPrivacyContributor;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rules\Password;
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
                '2026_12_30_000010_index_the_columns_password_policy_looks_up',
            ]);
    }

    #[Override]
    public function registeringPackage(): void
    {
        // <x-capell-password-policy::password-strength-meter input="#password" /> for host and admin password forms.
        Blade::componentNamespace('Capell\\PasswordPolicy\\View\\Components', self::$name);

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
            ->registerAdminSurface()
            ->registerSchedule(static function (Schedule $schedule): void {
                // Expiry is opt-in: the stale-password command marks users without checking the setting itself.
                $expiryEnabled = static fn (): bool => resolve(PasswordPolicySettingsResolver::class)->settings()->passwordExpiryEnabled;
                $schedule->command('capell:password-policy:send-expiry-warnings')->daily()->onOneServer()->withoutOverlapping()->when($expiryEnabled);
                $schedule->command('capell:password-policy:expire-stale')->daily()->onOneServer()->withoutOverlapping()->when($expiryEnabled);
            })
            ->registerPrivacyContributors()
            ->registerDefaultPasswordRule()
            ->registerPasswordResetListener();
    }

    /**
     * Makes Laravel's Password::defaults() follow the policy, so Filament's password reset page and any host flow that
     * uses Password::default() get the length, character and breach rules. A host that sets its own defaults later in
     * boot overrides this; use PasswordPolicyRule there to keep reuse and context-word checks as well.
     */
    private function registerDefaultPasswordRule(): self
    {
        if (config('capell-password-policy.apply_as_default_password_rule', true) === true) {
            Password::defaults(static fn (): Password => PasswordPolicyRule::laravelPasswordRule());
        }

        return $this;
    }

    /**
     * The forgot-password flow writes the password without going through the package's update action, so the change
     * is recorded from the framework's reset event.
     */
    private function registerPasswordResetListener(): self
    {
        Event::listen(PasswordReset::class, static function (PasswordReset $event): void {
            RecordPasswordResetAction::run($event->user);
        });

        return $this;
    }

    private function registerPrivacyContributors(): self
    {
        $this->app->tag([PasswordPolicyPrivacyContributor::class], PrivacySubjectRegistry::EXPORTER_TAG);
        $this->app->tag([PasswordPolicyPrivacyContributor::class], PrivacySubjectRegistry::ERASER_TAG);

        return $this;
    }

    private function registerSettingsWhenRegistryIsReady(): self
    {
        $this->surface()->settingsClass('password_policy', PasswordPolicySettings::class);
        $this->surface()->settingsSchema('password_policy', PasswordPolicySettingsSchema::class);

        $this->surface()->settingsMetadata(new SettingsGroupMetadata(
            group: 'password_policy',
            label: 'capell-password-policy::settings.title',
            icon: Heroicon::OutlinedKey,
            navigationGroup: 'settings',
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
