<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Security;

use Capell\Core\Contracts\Security\SecurityInventoryContributor;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Override;
use Spatie\LaravelSettings\Exceptions\MissingSettings;

final class PasswordPolicySecurityInventoryContributor implements SecurityInventoryContributor
{
    #[Override]
    public function prefix(): string
    {
        return 'password_policy';
    }

    #[Override]
    public function flags(): array
    {
        try {
            $enabled = resolve(PasswordPolicySettings::class)->compromised_password_checks_enabled;

            return ['compromised_checks_enabled' => $enabled, 'policy_source' => 'settings'];
        } catch (MissingSettings) {
            // The runtime resolver falls back to its disabled default in this case.
            return ['compromised_checks_enabled' => false, 'policy_source' => 'default'];
        }
    }
}
