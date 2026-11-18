<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\View\Components;

use Capell\PasswordPolicy\Data\ResolvedPasswordPolicySettingsData;
use Capell\PasswordPolicy\Support\PasswordPolicySettingsResolver;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use Override;

/**
 * Live guidance under a new-password field: the policy's rules as a checklist and a strength estimate.
 * The server-side PasswordPolicyRule stays authoritative; breach, reuse and name checks only run on submit.
 */
final class PasswordStrengthMeter extends Component
{
    /** @var list<array{key: string, label: string}> */
    public array $requirements;

    /** @var array{min: int, max: int, mixedCase: bool, numbers: bool, symbols: bool} */
    public array $rules;

    public function __construct(
        public string $input,
        public ?string $id = null,
        ?ResolvedPasswordPolicySettingsData $settings = null,
    ) {
        $settings ??= resolve(PasswordPolicySettingsResolver::class)->settings();
        $this->id ??= 'password-strength-' . bin2hex(random_bytes(4));

        $this->rules = [
            'min' => $settings->minimumPasswordLength,
            'max' => $settings->maximumPasswordLength,
            'mixedCase' => $settings->requireMixedCase,
            'numbers' => $settings->requireNumbers,
            'symbols' => $settings->requireSymbols,
        ];

        $this->requirements = array_values(array_filter([
            ['key' => 'min', 'label' => __('capell-password-policy::strength.requirement_min', ['min' => $settings->minimumPasswordLength])],
            ['key' => 'max', 'label' => __('capell-password-policy::strength.requirement_max', ['max' => $settings->maximumPasswordLength])],
            $settings->requireMixedCase ? ['key' => 'mixedCase', 'label' => __('capell-password-policy::strength.requirement_mixed')] : null,
            $settings->requireNumbers ? ['key' => 'numbers', 'label' => __('capell-password-policy::strength.requirement_numbers')] : null,
            $settings->requireSymbols ? ['key' => 'symbols', 'label' => __('capell-password-policy::strength.requirement_symbols')] : null,
        ]));
    }

    #[Override]
    public function render(): View
    {
        return view('capell-password-policy::password-strength-meter');
    }
}
