<?php

declare(strict_types=1);

use Capell\Core\Database\Factories\UserFactory;
use Capell\PasswordPolicy\Actions\BuildPasswordSecurityPostureReportAction;
use Capell\PasswordPolicy\Actions\EvaluatePasswordPolicyAction;
use Capell\PasswordPolicy\Actions\PrunePasswordHistoryAction;
use Capell\PasswordPolicy\Actions\SendPasswordExpiryWarningNotificationsAction;
use Capell\PasswordPolicy\Actions\UpdatePasswordAction;
use Capell\PasswordPolicy\Data\PasswordChangeData;
use Capell\PasswordPolicy\Health\PasswordPolicyHealthCheck;
use Capell\PasswordPolicy\Notifications\PasswordExpiryWarningNotification;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

uses()->group('password-policy');

it('does nothing when all password security settings are disabled', function (): void {
    $user = UserFactory::new()->create([
        'password' => Hash::make('old-password'),
        'must_change_password' => true,
        'password_changed_at' => now()->subYears(2),
    ]);

    $status = EvaluatePasswordPolicyAction::run($user);

    expect($status->shouldRedirect())->toBeFalse();
});

it('requires a password change for flagged users when force change is enabled', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->save();

    $user = UserFactory::new()->create([
        'must_change_password' => true,
    ]);

    $status = EvaluatePasswordPolicyAction::run($user);

    expect($status->mustChangePassword)->toBeTrue()
        ->and($status->reason)->toBe('forced');
});

it('requires a password change when password expiry is enabled and expired', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->save();

    $user = UserFactory::new()->create([
        'password_changed_at' => now()->subDays(31),
    ]);

    $status = EvaluatePasswordPolicyAction::run($user);

    expect($status->passwordExpired)->toBeTrue()
        ->and($status->reason)->toBe('expired');
});

it('still requires a forced change for flagged legacy users without a password timestamp', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->save();

    $user = UserFactory::new()->create([
        'must_change_password' => true,
        'password_changed_at' => null,
    ]);

    $status = EvaluatePasswordPolicyAction::run($user);

    expect($status->mustChangePassword)->toBeTrue()
        ->and($status->passwordExpired)->toBeFalse()
        ->and($status->reason)->toBe('forced');
});

it('updates the password, clears force change, and records the change time', function (): void {
    $user = UserFactory::new()->create([
        'password' => Hash::make('old-password'),
        'must_change_password' => true,
        'password_changed_at' => null,
    ]);

    UpdatePasswordAction::run(
        $user,
        new PasswordChangeData(
            password: 'new-password',
            passwordConfirmation: 'new-password',
            currentPassword: 'old-password',
        ),
    );

    $user->refresh();

    expect(Hash::check('new-password', $user->password))->toBeTrue()
        ->and((bool) $user->getAttribute('must_change_password'))->toBeFalse()
        ->and($user->getAttribute('password_changed_at'))->not->toBeNull();
});

it('blocks recently used passwords when password history is enabled', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->password_history_enabled = true;
    $settings->password_history_count = 5;
    $settings->save();

    $user = UserFactory::new()->create([
        'password' => Hash::make('old-password'),
    ]);

    UpdatePasswordAction::run(
        $user,
        new PasswordChangeData(
            password: 'new-password',
            passwordConfirmation: 'new-password',
            currentPassword: 'old-password',
        ),
    );

    $user->refresh();

    expect(function () use ($user): void {
        UpdatePasswordAction::run(
            $user,
            new PasswordChangeData(
                password: 'old-password',
                passwordConfirmation: 'old-password',
                currentPassword: 'new-password',
            ),
        );
    })->toThrow(ValidationException::class);
});

it('reports password security posture and panel-aware forced change urls', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->password_expiry_enabled = true;
    $settings->password_history_enabled = true;
    $settings->compromised_password_checks_enabled = true;
    $settings->save();

    $report = BuildPasswordSecurityPostureReportAction::run(['admin']);

    expect($report->forceChangeEnabled)->toBeTrue()
        ->and($report->passwordExpiryEnabled)->toBeTrue()
        ->and($report->passwordHistoryEnabled)->toBeTrue()
        ->and($report->compromisedPasswordChecksEnabled)->toBeTrue()
        ->and($report->userColumnsInstalled)->toBeTrue()
        ->and($report->historyTableInstalled)->toBeTrue()
        ->and($report->forcedChangeUrls['admin'] ?? null)->toContain('/admin/password-policy/change-password')
        ->and((new PasswordPolicyHealthCheck)->securityPosture(['admin'])->forcedChangeUrls)
        ->toHaveKey('admin');
});

it('sends password expiry warning notifications for users inside the warning window', function (): void {
    Notification::fake();

    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->password_expiry_warning_notifications_enabled = true;
    $settings->password_expiry_warning_days = 7;
    $settings->save();

    $now = CarbonImmutable::parse('2026-06-16 12:00:00', 'UTC');
    $matchedUser = UserFactory::new()->create([
        'password_changed_at' => $now->subDays(27),
        'must_change_password' => false,
    ]);
    $freshUser = UserFactory::new()->create([
        'password_changed_at' => $now->subDays(10),
        'must_change_password' => false,
    ]);
    $flaggedUser = UserFactory::new()->create([
        'password_changed_at' => $now->subDays(27),
        'must_change_password' => true,
    ]);
    $expiredUser = UserFactory::new()->create([
        'password_changed_at' => $now->subDays(31),
        'must_change_password' => false,
    ]);

    $sent = SendPasswordExpiryWarningNotificationsAction::run($now);

    expect($sent)->toBe(1);

    Notification::assertSentTo($matchedUser, PasswordExpiryWarningNotification::class);
    Notification::assertNotSentTo($freshUser, PasswordExpiryWarningNotification::class);
    Notification::assertNotSentTo($flaggedUser, PasswordExpiryWarningNotification::class);
    Notification::assertNotSentTo($expiredUser, PasswordExpiryWarningNotification::class);
});

it('sends password expiry warning notifications once per password change', function (): void {
    Notification::fake();

    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->password_expiry_warning_notifications_enabled = true;
    $settings->password_expiry_warning_days = 7;
    $settings->save();

    $now = CarbonImmutable::parse('2026-06-16 12:00:00', 'UTC');
    $user = UserFactory::new()->create([
        'password_changed_at' => $now->subDays(27),
        'password_expiry_warning_sent_at' => null,
        'must_change_password' => false,
    ]);

    expect(SendPasswordExpiryWarningNotificationsAction::run($now))->toBe(1)
        ->and(SendPasswordExpiryWarningNotificationsAction::run($now))->toBe(0);

    Notification::assertSentToTimes($user, PasswordExpiryWarningNotification::class, 1);

    $user->forceFill([
        'password_changed_at' => $now->subDays(26),
        'password_expiry_warning_sent_at' => $now->subDays(27),
    ])->save();

    expect(SendPasswordExpiryWarningNotificationsAction::run($now))->toBe(1);

    Notification::assertSentToTimes($user->refresh(), PasswordExpiryWarningNotification::class, 2);
});

it('records password expiry notification once per password change', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->save();

    $user = UserFactory::new()->create([
        'password_changed_at' => now()->subDays(31),
        'password_expired_notified_at' => null,
    ]);

    $action = new EvaluatePasswordPolicyAction;
    $firstStatus = $action->handle($user);
    $firstNotifiedAt = CarbonImmutable::parse(passwordPolicyStringAttribute($user, 'password_expired_notified_at'));
    $secondStatus = $action->handle($user);
    $secondNotifiedAt = CarbonImmutable::parse(passwordPolicyStringAttribute($user, 'password_expired_notified_at'));

    expect($firstStatus->passwordExpired)->toBeTrue()
        ->and($secondStatus->passwordExpired)->toBeTrue()
        ->and($firstNotifiedAt)->not->toBeNull()
        ->and($secondNotifiedAt->getTimestamp())->toBe($firstNotifiedAt->getTimestamp());

    $user->forceFill([
        'password_changed_at' => now()->subDays(31),
        'password_expired_notified_at' => now()->subDays(40),
    ])->save();

    EvaluatePasswordPolicyAction::run($user);

    expect(CarbonImmutable::parse(passwordPolicyStringAttribute($user, 'password_expired_notified_at'))->getTimestamp())
        ->toBeGreaterThan(now()->subDays(40)->getTimestamp());
});

it('clears password policy notification markers when the password changes', function (): void {
    $user = UserFactory::new()->create([
        'password' => Hash::make('old-password'),
        'password_expiry_warning_sent_at' => now(),
        'password_expired_notified_at' => now(),
    ]);

    UpdatePasswordAction::run(
        $user,
        new PasswordChangeData(
            password: 'new-password',
            passwordConfirmation: 'new-password',
            currentPassword: 'old-password',
        ),
    );

    $user->refresh();

    expect($user->getAttribute('password_expiry_warning_sent_at'))->toBeNull()
        ->and($user->getAttribute('password_expired_notified_at'))->toBeNull();
});

it('does not send password expiry warnings when warning notifications are disabled', function (): void {
    Notification::fake();

    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_warning_notifications_enabled = false;
    $settings->save();

    $user = UserFactory::new()->create([
        'password_changed_at' => CarbonImmutable::parse('2026-06-16 12:00:00', 'UTC')->subDays(27),
        'must_change_password' => false,
    ]);

    expect(SendPasswordExpiryWarningNotificationsAction::run(CarbonImmutable::parse('2026-06-16 12:00:00', 'UTC')))->toBe(0);

    Notification::assertNotSentTo($user, PasswordExpiryWarningNotification::class);
});

it('prunes password history per user while preserving the most recent hashes', function (): void {
    $firstUser = UserFactory::new()->create();
    $secondUser = UserFactory::new()->create();

    passwordPolicyInsertHistoryRows(passwordPolicyIntegerKey($firstUser), [
        'first-oldest' => '2026-01-01 00:00:00',
        'first-old' => '2026-01-02 00:00:00',
        'first-recent' => '2026-01-03 00:00:00',
        'first-newest' => '2026-01-04 00:00:00',
    ]);
    passwordPolicyInsertHistoryRows(passwordPolicyIntegerKey($secondUser), [
        'second-oldest' => '2026-01-01 00:00:00',
        'second-newest' => '2026-01-02 00:00:00',
    ]);

    expect(PrunePasswordHistoryAction::run(keepCount: 2, userId: passwordPolicyIntegerKey($firstUser), dryRun: true))->toBe(2)
        ->and(DB::table('password_policy_password_histories')->count())->toBe(6);

    expect(PrunePasswordHistoryAction::run(keepCount: 2, userId: passwordPolicyIntegerKey($firstUser)))->toBe(2);

    $firstUserHashes = DB::table('password_policy_password_histories')
        ->where('user_id', $firstUser->getKey())
        ->orderBy('created_at')
        ->pluck('password')
        ->all();
    $secondUserHashes = DB::table('password_policy_password_histories')
        ->where('user_id', $secondUser->getKey())
        ->orderBy('created_at')
        ->pluck('password')
        ->all();

    expect($firstUserHashes)->toBe(['first-recent', 'first-newest'])
        ->and($secondUserHashes)->toBe(['second-oldest', 'second-newest']);
});

it('validates prune password history command options and supports dry runs', function (): void {
    $user = UserFactory::new()->create();
    passwordPolicyInsertHistoryRows(passwordPolicyIntegerKey($user), [
        'oldest' => '2026-01-01 00:00:00',
        'newest' => '2026-01-02 00:00:00',
    ]);

    test()->artisan('capell:password-policy:prune-history', ['--keep' => '0'])
        ->assertFailed();

    test()->artisan('capell:password-policy:prune-history', [
        '--keep' => '1',
        '--user-id' => (string) passwordPolicyIntegerKey($user),
        '--dry-run' => true,
    ])->assertSuccessful();

    expect(DB::table('password_policy_password_histories')->where('user_id', $user->getKey())->count())->toBe(2);
});

/**
 * @param  array<string, string>  $passwordsByCreatedAt
 */
function passwordPolicyInsertHistoryRows(int $userId, array $passwordsByCreatedAt): void
{
    foreach ($passwordsByCreatedAt as $password => $createdAt) {
        DB::table('password_policy_password_histories')->insert([
            'user_id' => $userId,
            'password' => $password,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}

function passwordPolicyIntegerKey(Model $model): int
{
    $key = $model->getKey();

    if (! is_int($key)) {
        throw new LogicException('Expected an integer model key.');
    }

    return $key;
}

function passwordPolicyStringAttribute(Model $model, string $attribute): string
{
    $value = $model->refresh()->getAttribute($attribute);

    if (! is_string($value)) {
        throw new LogicException("Expected [{$attribute}] to be a string.");
    }

    return $value;
}
