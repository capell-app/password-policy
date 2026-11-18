<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Tests;

use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Facades\CapellCore;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Capell\Tests\AbstractTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Foundation\Application;
use Livewire\LivewireServiceProvider;
use Override;

abstract class PasswordPolicyTestCase extends AbstractTestCase
{
    use CreatesAdminUser;

    protected bool $migratedCompromisedChecksDefault = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->registerAndMigrateSettings(
            CapellCore::getSettingMigrations(),
            __DIR__ . '/../../../vendor/capell-app/core/database/settings',
        );

        $this->registerAndMigrateSettings(
            CapellAdmin::getSettingMigrations(),
            __DIR__ . '/../../../vendor/capell-app/admin/database/settings',
        );

        $this->registerAndMigrateSettings(
            [
                '2026_05_10_190864_01_create_password_policy_settings',
                '2026_06_04_000001_01_add_password_complexity_settings',
                '2026_06_16_000001_01_add_password_expiry_warning_settings',
                '2026_11_16_000001_01_add_nist_password_settings',
            ],
            __DIR__ . '/../database/settings',
        );

        // Breach checks start on for new installs. Record that default, then switch them off so tests never reach the
        // live range API; tests that exercise the check enable it and fake HTTP themselves.
        $settings = PasswordPolicySettings::instance();
        $this->migratedCompromisedChecksDefault = $settings->compromised_password_checks_enabled;
        $settings->compromised_password_checks_enabled = false;
        $settings->save();
    }

    protected function getPackageServiceName(): string
    {
        return 'capell-password-policy';
    }

    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [
            ...parent::getPackageProviders($app),
            AdminServiceProvider::class,
            AdminPanelProvider::class,
            LivewireServiceProvider::class,
            PasswordPolicyServiceProvider::class,
        ];
    }

    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);

        CapellCore::forcePackageInstalled(AdminServiceProvider::$packageName);
        CapellCore::forcePackageInstalled(PasswordPolicyServiceProvider::$packageName);
    }

    #[Override]
    protected function registerPackageConfigs(Application $app, ?array $packages = null): void
    {
        parent::registerPackageConfigs($app, $packages);

        $this->registerPublishConfig('admin');
        $this->registerPublishConfig('password-policy');
    }
}
