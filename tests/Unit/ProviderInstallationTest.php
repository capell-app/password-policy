<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Bridges\UserResourceBridge;
use Capell\Admin\Contracts\Extenders\AdminPanelExtender;
use Capell\Admin\Data\Bridges\AdminBridgeContextData;
use Capell\Admin\Data\Schemas\UserSchemaContextData;
use Capell\Admin\Support\Bridges\AdminBridgeRegistrar;
use Capell\Admin\Support\Bridges\UserResourceBridgeResolver;
use Capell\Core\Support\Packages\PackageSurfaceRegistrar;
use Capell\PasswordPolicy\Actions\ValidatePasswordChangeAction;
use Capell\PasswordPolicy\Bridges\PasswordPolicyAdminBridge;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyPanelExtender;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyUserResourceBridge;
use Capell\PasswordPolicy\Filament\Pages\ForcedPasswordChangePage;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Capell\Tests\Support\PackageInstallationSurfaceSnapshot;
use Capell\Tests\Support\PackageInstallationTestCase;
use Filament\Panel;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;

it('matches every fresh installed surface after metadata boot and repeated installation refresh', function (): void {
    $fresh = [];
    PackageInstallationTestCase::assertFreshInstalledBoot('password-policy', static function (Application $app) use (&$fresh): void {
        $fresh = PackageInstallationSurfaceSnapshot::capture($app);
        expect(array_filter(iterator_to_array($app->tagged(AdminPanelExtender::TAG)), static fn (mixed $extender): bool => $extender instanceof PasswordPolicyPanelExtender))->toHaveCount(1)
            ->and(array_filter(iterator_to_array($app->tagged(UserResourceBridge::TAG)), static fn (mixed $bridge): bool => $bridge instanceof PasswordPolicyUserResourceBridge))->toHaveCount(1);
    });

    PackageInstallationTestCase::assertInProcessInstallation('password-policy', static function (Application $app, Closure $refresh) use ($fresh): void {
        $app->register(PasswordPolicyServiceProvider::class);
        expect(array_filter(iterator_to_array($app->tagged(AdminPanelExtender::TAG)), static fn (mixed $extender): bool => $extender instanceof PasswordPolicyPanelExtender))->toHaveCount(1);
        $refresh();
        $actual = PackageInstallationSurfaceSnapshot::capture($app);
        foreach ($fresh as $surface => $expected) {
            expect($actual[$surface])->toBe($expected, $surface);
        }

        $refresh();
        $actual = PackageInstallationSurfaceSnapshot::capture($app);
        foreach ($fresh as $surface => $expected) {
            expect($actual[$surface])->toBe($expected, $surface);
        }
    });
});

it('does not resolve unrelated transient panel extenders during registration', function (): void {
    app()->bind('password-policy-unrelated-panel-extender-probe', static function (): never {
        throw new RuntimeException('Unrelated panel extender was resolved during registration.');
    });
    app()->tag('password-policy-unrelated-panel-extender-probe', AdminPanelExtender::TAG);

    new PasswordPolicyServiceProvider(app())->registeringPackage();
    app()->make(PackageSurfaceRegistrar::class)->duringPackageInstallation(static function (): void {
        new PasswordPolicyAdminBridge()->register(
            app()->make(AdminBridgeRegistrar::class),
            AdminBridgeContextData::forPackage(PasswordPolicyServiceProvider::$packageName),
        );
    });

    $panel = Panel::make();
    app()->make(PasswordPolicyPanelExtender::class)->extend($panel);

    expect($panel->getPages())->toContain(ForcedPasswordChangePage::class);
});

it('gates retained user bridges at consumption when configuration changes', function (): void {
    InstalledRuntimeState::run(static function (): void {
        $app = InstalledRuntimeTestCase::boot(InstalledRuntimeParity::manifest('password-policy'), true, static function (Application $app): void {
            $app->make(Repository::class)->set('capell-password-policy.enabled', false);
        });
        ValidatePasswordChangeAction::mock()->shouldReceive('handle')->once();
        $resolver = $app->make(UserResourceBridgeResolver::class);
        $data = ['password' => 'test-password'];
        $context = UserSchemaContextData::forCreate();

        expect($resolver->mutateDataBeforeCreate($data, $context))->toBe($data);
        config(['capell-password-policy.enabled' => true]);
        expect($resolver->mutateDataBeforeCreate($data, $context))->toBe($data);
        config(['capell-password-policy.enabled' => false]);
        expect($resolver->mutateDataBeforeCreate($data, $context))->toBe($data);
    });
});
