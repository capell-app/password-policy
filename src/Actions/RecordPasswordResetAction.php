<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Actions;

use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\PasswordPolicy\Enums\PasswordPolicyLifecycleEvent;
use Capell\PasswordPolicy\Events\PasswordChanged;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Brings the policy's bookkeeping up to date after a password was set through the forgot-password flow.
 *
 * The reset page validates the new password with Password::defaults() and writes it itself, so the policy never
 * sees the change otherwise: the previous hash would stay out of the history, the change time would keep the old
 * value (leaving the account expired or flagged) and no lifecycle event would fire.
 */
class RecordPasswordResetAction
{
    use AsFake;
    use AsObject;

    public function handle(Authenticatable $user): void
    {
        if (! $user instanceof Model) {
            return;
        }

        $previousHash = $user->getPrevious()['password'] ?? null;

        if (is_string($previousHash) && $previousHash !== '') {
            RecordPasswordHistoryAction::run($user, $previousHash);
        }

        $schema = resolve(RuntimeSchemaState::class);
        $values = [];

        foreach ([
            'password_changed_at' => now(),
            'password_expiry_warning_sent_at' => null,
            'password_expired_notified_at' => null,
            'must_change_password' => false,
        ] as $column => $value) {
            if ($schema->hasColumn($user->getTable(), $column)) {
                $values[$column] = $value;
            }
        }

        if ($values !== []) {
            $user->forceFill($values)->saveQuietly();
        }

        RevokeOtherSessionsAction::run($user);

        NotifyPasswordPolicyLifecycleEventAction::run(
            PasswordPolicyLifecycleEvent::PasswordChanged,
            new PasswordChanged($user, 'password-policy.password-reset'),
        );
    }
}
