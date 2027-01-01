<?php

declare(strict_types=1);

use Capell\Core\Data\Manifest\ExtensionProviderData;
use Capell\Core\Data\Runtime\RuntimeRoleSelectionData;
use Capell\Core\Enums\RuntimeRole;
use Capell\Core\Support\Packages\InstalledRuntimeLifecycle;
use Capell\Core\Support\Runtime\RuntimeRoleProviderPolicy;
use Capell\Core\Support\Runtime\RuntimeRoleResolver;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\PasswordPolicy\Rules\PasswordPolicyRule;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Validation\Rules\Password;

it('matches fresh installed boot after in-process installation and repeated refresh', function (): void {
    InstalledRuntimeParity::assertPackage('password-policy');
});

it('keeps the password rule, the reset record and the strength meter in every runtime role', function (RuntimeRole $role): void {
    InstalledRuntimeState::run(static function () use ($role): void {
        $manifest = InstalledRuntimeParity::manifest('password-policy');
        $app = InstalledRuntimeTestCase::boot(
            $manifest,
            true,
            static function (Application $app) use ($role): void {
                $app->instance(RuntimeRoleResolver::class, new RuntimeRoleResolver(RuntimeRoleSelectionData::fromConfiguredValue($role->value)));
            },
            sourceRoot: dirname(__DIR__, 3),
            runtimeRole: $role,
        );

        // A public server has the sign-up and password reset forms, so its role must be offered the provider too.
        expect(new RuntimeRoleProviderPolicy()->extensionProviders(ExtensionProviderData::fromArray($manifest['providers']), $role))
            ->toContain(PasswordPolicyServiceProvider::class)
            ->and($app->make(InstalledRuntimeLifecycle::class)->failures())->toBe([])
            ->and(Password::default()->appliedRules())->toBe(PasswordPolicyRule::laravelPasswordRule()->appliedRules())
            ->and(Password::default()->appliedRules())->not->toBe(Password::min(8)->appliedRules())
            ->and($app->make(Dispatcher::class)->hasListeners(PasswordReset::class))->toBeTrue()
            ->and($app->make('blade.compiler')->getClassComponentNamespaces())->toHaveKey('capell-password-policy');
    });
})->with(RuntimeRole::deploymentRoles());
