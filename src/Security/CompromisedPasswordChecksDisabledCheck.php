<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Security;

use Capell\Core\Contracts\Security\SecurityWeaknessCheck;
use Capell\Core\Data\Security\SecurityPostureInventoryData;
use Capell\Core\Data\Security\SecurityWeaknessFindingData;
use Capell\Core\Enums\Security\SecurityFindingSource;
use Capell\Core\Enums\Security\SecurityWeaknessSeverity;
use Override;

/** Missing observations produce an incomplete finding rather than a silent resolution. */
final class CompromisedPasswordChecksDisabledCheck implements SecurityWeaknessCheck
{
    #[Override]
    public function weaknessId(): string
    {
        return 'password_policy.compromised_checks_disabled';
    }

    #[Override]
    public function detect(SecurityPostureInventoryData $inventory): array
    {
        $enabled = $inventory->flag('password_policy.compromised_checks_enabled');
        if ($enabled === true) {
            return [];
        }

        return [$this->finding('policy', ['enabled' => $enabled, 'source' => $inventory->flag('password_policy.policy_source'), 'observation' => is_bool($enabled) ? 'known' : 'missing'])];
    }

    /** @param array<string, mixed> $evidence */
    private function finding(string $key, array $evidence): SecurityWeaknessFindingData
    {
        return new SecurityWeaknessFindingData(
            weaknessId: $this->weaknessId(),
            fingerprint: SecurityWeaknessFindingData::fingerprintFor($this->weaknessId(), $key),
            severity: SecurityWeaknessSeverity::Medium,
            source: SecurityFindingSource::Builtin,
            title: __('capell-password-policy::security.title'),
            summary: __('capell-password-policy::security.summary'),
            evidence: $evidence,
            composerName: 'capell-app/password-policy',
            recommendedAction: __('capell-password-policy::security.action'),
        );
    }
}
