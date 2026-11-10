<?php

declare(strict_types=1);

use Capell\Core\Contracts\Security\SecurityInventoryContributor;
use Capell\Core\Contracts\Security\SecurityWeaknessCheck;
use Capell\Core\Data\Security\SecurityPostureInventoryData;
use Capell\Core\Enums\Security\SecurityWeaknessSeverity;
use Capell\Core\Support\Security\SecurityWeaknessRegistry;
use Capell\PasswordPolicy\Security\CompromisedPasswordChecksDisabledCheck;
use Capell\PasswordPolicy\Security\PasswordPolicySecurityInventoryContributor;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Carbon\CarbonImmutable;

it('registers the package security check and contributor', function (): void {
    expect(resolve(SecurityWeaknessRegistry::class)->isValid('password_policy.compromised_checks_disabled'))->toBeTrue()
        ->and(collect(app()->tagged(SecurityWeaknessCheck::TAG))->contains(fn (object $check): bool => $check instanceof CompromisedPasswordChecksDisabledCheck))->toBeTrue()
        ->and(collect(app()->tagged(SecurityInventoryContributor::TAG))->contains(fn (object $contributor): bool => $contributor instanceof PasswordPolicySecurityInventoryContributor))->toBeTrue();
});

it('detects disabled and unknown policies without disclosing secrets', function (): void {
    $check = new CompromisedPasswordChecksDisabledCheck;
    $inventory = fn (array $flags): SecurityPostureInventoryData => new SecurityPostureInventoryData(null, [], $flags, [], CarbonImmutable::now());
    $disabled = $check->detect($inventory(['password_policy.compromised_checks_enabled' => false, 'password_policy.policy_source' => 'settings']))[0];
    $unknown = $check->detect($inventory([]))[0];
    expect($disabled->severity)->toBe(SecurityWeaknessSeverity::Medium)
        ->and($disabled->evidence)->toBe(['enabled' => false, 'source' => 'settings', 'observation' => 'known'])
        ->and($disabled->remediable)->toBeFalse()
        ->and($unknown->evidence['observation'])->toBe('missing')
        ->and($unknown->fingerprint)->toBe($disabled->fingerprint)
        ->and($check->detect($inventory(['password_policy.compromised_checks_enabled' => true])))->toBe([]);
});

it('reads the effective flag from password policy settings', function (): void {
    $settings = resolve(PasswordPolicySettings::class);
    $settings->compromised_password_checks_enabled = true;
    $settings->save();
    app()->forgetInstance(PasswordPolicySettings::class);
    $contributor = new PasswordPolicySecurityInventoryContributor;
    expect($contributor->prefix())->toBe('password_policy')
        ->and($contributor->flags())->toBe(['compromised_checks_enabled' => true, 'policy_source' => 'settings']);
});
