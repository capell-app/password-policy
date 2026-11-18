<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Actions;

use Capell\PasswordPolicy\Data\PasswordChangeData;
use Capell\PasswordPolicy\Rules\PasswordPolicyRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class ValidatePasswordChangeAction
{
    use AsFake;
    use AsObject;

    private const int MAX_CURRENT_PASSWORD_ATTEMPTS = 5;

    private const int CURRENT_PASSWORD_DECAY_SECONDS = 900;

    public function handle(?Model $user, PasswordChangeData $input, bool $checkCompromisedPasswords): void
    {
        if ($user instanceof Model && $input->requireCurrentPassword) {
            $this->assertCurrentPassword($user, (string) $input->currentPassword);
        }

        Validator::make([
            'password' => $input->password,
            'password_confirmation' => $input->passwordConfirmation,
        ], [
            'password' => [
                'required',
                'confirmed',
                PasswordPolicyRule::forUser($user)->withCompromisedPasswordCheck($checkCompromisedPasswords),
            ],
        ], [
            'password.required' => __('capell-password-policy::validation.password_required'),
            'password.confirmed' => __('capell-password-policy::validation.password_confirmed'),
        ])->validate();
    }

    /**
     * Guessing the current password through the change form is as good as guessing it at login, so it is throttled
     * per user and a correct password clears the count.
     */
    private function assertCurrentPassword(Model $user, string $currentPassword): void
    {
        $key = 'capell-password-policy:current-password:' . $user->getTable() . ':' . (is_scalar($user->getKey()) ? $user->getKey() : '');

        if (RateLimiter::hit($key, self::CURRENT_PASSWORD_DECAY_SECONDS) > self::MAX_CURRENT_PASSWORD_ATTEMPTS) {
            throw ValidationException::withMessages([
                'current_password' => __('capell-password-policy::validation.current_password_throttled', [
                    'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
                ]),
            ]);
        }

        if (! Hash::check($currentPassword, (string) $user->getAttribute('password'))) {
            throw ValidationException::withMessages([
                'current_password' => __('capell-password-policy::validation.current_password'),
            ]);
        }

        RateLimiter::clear($key);
    }
}
