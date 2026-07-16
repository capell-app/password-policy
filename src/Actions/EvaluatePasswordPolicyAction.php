<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Actions;

use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\PasswordPolicy\Data\PasswordPolicyStatusData;
use Capell\PasswordPolicy\Enums\PasswordPolicyLifecycleEvent;
use Capell\PasswordPolicy\Events\PasswordExpired;
use Capell\PasswordPolicy\Support\PasswordPolicySettingsResolver;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class EvaluatePasswordPolicyAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $user): PasswordPolicyStatusData
    {
        $settings = resolve(PasswordPolicySettingsResolver::class)->settings();
        $schema = resolve(RuntimeSchemaState::class);

        if ($settings->forceChangeEnabled && $schema->hasColumn($user->getTable(), 'must_change_password') && (bool) $user->getAttribute('must_change_password')) {
            return new PasswordPolicyStatusData(
                mustChangePassword: true,
                passwordExpired: false,
                reason: 'forced',
            );
        }

        if (! $settings->passwordExpiryEnabled || ! $schema->hasColumn($user->getTable(), 'password_changed_at')) {
            return new PasswordPolicyStatusData(false, false);
        }

        $changedAtValue = $user->getAttribute('password_changed_at');
        $changedAt = $changedAtValue instanceof CarbonInterface
            ? CarbonImmutable::instance($changedAtValue)
            : $this->parseChangedAt($changedAtValue);

        if (! $changedAt instanceof CarbonImmutable) {
            return new PasswordPolicyStatusData(false, false);
        }

        $expiresAt = $changedAt->addDays(max(1, $settings->passwordExpiryDays));
        $passwordExpired = $expiresAt->isPast();

        if ($passwordExpired) {
            $this->notifyPasswordExpiredOnce($user, $expiresAt, $schema);
        }

        return new PasswordPolicyStatusData(
            mustChangePassword: false,
            passwordExpired: $passwordExpired,
            reason: $passwordExpired ? 'expired' : null,
        );
    }

    private function notifyPasswordExpiredOnce(Model $user, CarbonImmutable $expiresAt, RuntimeSchemaState $schema): void
    {
        if (! $schema->hasColumn($user->getTable(), 'password_expired_notified_at')) {
            NotifyPasswordPolicyLifecycleEventAction::run(
                PasswordPolicyLifecycleEvent::PasswordExpired,
                new PasswordExpired($user, $expiresAt),
            );

            return;
        }

        $notifiedAt = $this->parseChangedAt($user->getAttribute('password_expired_notified_at'));
        $changedAt = $this->parseChangedAt($user->getAttribute('password_changed_at'));

        if ($notifiedAt instanceof CarbonImmutable && (! $changedAt instanceof CarbonImmutable || $notifiedAt->gte($changedAt))) {
            return;
        }

        NotifyPasswordPolicyLifecycleEventAction::run(
            PasswordPolicyLifecycleEvent::PasswordExpired,
            new PasswordExpired($user, $expiresAt),
        );

        $user->forceFill(['password_expired_notified_at' => CarbonImmutable::now()])->save();
    }

    private function parseChangedAt(mixed $changedAtValue): ?CarbonImmutable
    {
        if ($changedAtValue instanceof CarbonInterface) {
            return CarbonImmutable::instance($changedAtValue);
        }

        if (! is_string($changedAtValue) || $changedAtValue === '') {
            return null;
        }

        return CarbonImmutable::parse($changedAtValue);
    }
}
