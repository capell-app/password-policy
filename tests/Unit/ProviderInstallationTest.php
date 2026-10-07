<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Bridges\UserResourceBridge;
use Capell\Admin\Contracts\Extenders\AdminPanelExtender;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyPanelExtender;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyUserResourceBridge;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\Tests\Support\PackageInstallationSurfaceSnapshot;
use Capell\Tests\Support\PackageInstallationTestCase;
use Illuminate\Foundation\Application;

it('matches every fresh installed surface after metadata boot and repeated installation refresh', function (): void {
    $fresh = [];
    PackageInstallationTestCase::assertFreshInstalledBoot('password-policy', static function (Application $app) use (&$fresh): void {
        $fresh = PackageInstallationSurfaceSnapshot::capture($app);
        expect(iterator_to_array($app->tagged(AdminPanelExtender::TAG)))->toHaveCount(1)
            ->and(array_filter(iterator_to_array($app->tagged(UserResourceBridge::TAG)), static fn (mixed $bridge): bool => $bridge instanceof PasswordPolicyUserResourceBridge))->toHaveCount(1);
    });

    PackageInstallationTestCase::assertInProcessInstallation('password-policy', static function (Application $app, Closure $refresh) use ($fresh): void {
        $app->register(PasswordPolicyServiceProvider::class);
        expect(iterator_to_array($app->tagged(AdminPanelExtender::TAG)))->toHaveCount(1)
            ->and(iterator_to_array($app->tagged(AdminPanelExtender::TAG))[0])->toBeInstanceOf(PasswordPolicyPanelExtender::class);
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
