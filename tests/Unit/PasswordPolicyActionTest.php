<?php

declare(strict_types=1);

use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Database\Factories\UserFactory;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\Core\Models\RoleAssignment;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\Core\Support\TableName;
use Capell\PasswordPolicy\Actions\BuildPasswordHistoryPrivacyExportAction;
use Capell\PasswordPolicy\Actions\BuildPasswordSecurityPostureReportAction;
use Capell\PasswordPolicy\Actions\ErasePasswordHistoryAction;
use Capell\PasswordPolicy\Actions\EvaluatePasswordPolicyAction;
use Capell\PasswordPolicy\Actions\PrunePasswordHistoryAction;
use Capell\PasswordPolicy\Actions\SendPasswordExpiryWarningNotificationsAction;
use Capell\PasswordPolicy\Actions\UpdatePasswordAction;
use Capell\PasswordPolicy\Data\PasswordChangeData;
use Capell\PasswordPolicy\Health\PasswordPolicyHealthCheck;
use Capell\PasswordPolicy\Notifications\PasswordExpiryWarningNotification;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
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

// Red before: every account in the application's users table was written to and flagged, customers included.
it("leaves an application's own customers out of the daily expiry work", function (): void {
    Notification::fake();
    config(['capell.install.mode' => 'embedded']);

    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->password_expiry_warning_notifications_enabled = true;
    $settings->password_expiry_warning_days = 7;
    $settings->save();

    $now = CarbonImmutable::now();
    $customer = UserFactory::new()->create(['password_changed_at' => $now->subDays(27)]);
    $expiredCustomer = UserFactory::new()->create(['password_changed_at' => $now->subDays(40)]);
    $editor = UserFactory::new()->create(['password_changed_at' => $now->subDays(27)]);
    $expiredEditor = UserFactory::new()->create(['password_changed_at' => $now->subDays(40)]);

    foreach ([$editor, $expiredEditor] as $person) {
        RoleAssignment::query()->create([
            'assignable_type' => $person->getMorphClass(),
            'assignable_id' => $person->getKey(),
            'template' => 'editor',
        ]);
    }

    SendPasswordExpiryWarningNotificationsAction::run($now);
    Artisan::call('capell:password-policy:expire-stale');

    Notification::assertSentTo($editor, PasswordExpiryWarningNotification::class);
    Notification::assertNotSentTo($customer, PasswordExpiryWarningNotification::class);
    expect((bool) $expiredEditor->refresh()->getAttribute('must_change_password'))->toBeTrue()
        ->and((bool) $expiredCustomer->refresh()->getAttribute('must_change_password'))->toBeFalse();
});

// Red before: an account made by the application's code had no date, so its password never ran out.
it('starts the clock for an account without a password date, and asks nobody at once', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->save();
    CarbonImmutable::setTestNow('2026-05-01 09:00:00');
    $dateOf = static fn (Model $user): ?string => is_string($date = DB::table('users')->where('id', $user->getKey())->value('password_changed_at')) ? substr($date, 0, 10) : null;

    $undated = UserFactory::new()->create(['password_changed_at' => null]);
    $dated = UserFactory::new()->create(['password_changed_at' => '2026-04-20 09:00:00']);

    Artisan::call('capell:password-policy:expire-stale', ['--dry-run' => true]);
    expect($dateOf($undated))->toBeNull();

    Artisan::call('capell:password-policy:expire-stale');
    expect($dateOf($undated))->toBe('2026-05-01')
        ->and($dateOf($dated))->toBe('2026-04-20')
        ->and((bool) $undated->refresh()->getAttribute('must_change_password'))->toBeFalse();

    CarbonImmutable::setTestNow('2026-06-02 09:00:00');
    Artisan::call('capell:password-policy:expire-stale');
    expect((bool) $undated->refresh()->getAttribute('must_change_password'))->toBeTrue();
    CarbonImmutable::setTestNow();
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

// Red before: the first failing email ended the run, so nobody after it was warned.
it('still warns the others when one email cannot be sent', function (): void {
    config(['queue.default' => 'sync', 'mail.default' => 'array']);

    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->password_expiry_warning_notifications_enabled = true;
    $settings->password_expiry_warning_days = 7;
    $settings->save();

    $now = CarbonImmutable::parse('2026-06-16 12:00:00', 'UTC');
    $unreachable = UserFactory::new()->create(['password_changed_at' => $now->subDays(27)]);
    $reachable = UserFactory::new()->create(['password_changed_at' => $now->subDays(27)]);

    EventFacade::listen(NotificationSending::class, static function (NotificationSending $event) use ($unreachable): void {
        throw_if(data_get($event->notifiable, 'id') === $unreachable->getKey(), RuntimeException::class, 'Mailbox unavailable.');
    });

    SendPasswordExpiryWarningNotificationsAction::run($now);

    expect($reachable->refresh()->getAttribute('password_expiry_warning_sent_at'))->not->toBeNull()
        ->and($unreachable->refresh()->getAttribute('password_expiry_warning_sent_at'))->toBeNull();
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
        ->oldest()
        ->pluck('password')
        ->all();
    $secondUserHashes = DB::table('password_policy_password_histories')
        ->where('user_id', $secondUser->getKey())->oldest()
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

    capell_artisan('capell:password-policy:prune-history', ['--keep' => '0'])
        ->assertFailed();

    capell_artisan('capell:password-policy:prune-history', [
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

it('throttles repeated wrong current passwords and clears the count on a correct one', function (): void {
    RateLimiter::clear('capell-password-policy:current-password:users:1');
    $user = UserFactory::new()->create(['password' => Hash::make('old-password')]);
    $attempt = static fn (string $current): PasswordChangeData => new PasswordChangeData(
        password: 'Brand-new-Passw0rd!x',
        passwordConfirmation: 'Brand-new-Passw0rd!x',
        currentPassword: $current,
        requireCurrentPassword: true,
    );

    foreach (range(1, 5) as $_) {
        expect(fn () => UpdatePasswordAction::run($user, $attempt('wrong')))
            ->toThrow(ValidationException::class, __('capell-password-policy::validation.current_password'));
    }

    // The sixth attempt is refused even with the right password.
    expect(fn () => UpdatePasswordAction::run($user, $attempt('old-password')))
        ->toThrow(ValidationException::class, 'Too many incorrect current passwords');
    expect(Hash::check('old-password', (string) $user->refresh()->password))->toBeTrue();

    RateLimiter::clear('capell-password-policy:current-password:' . $user->getTable() . ':' . $user->id);
    UpdatePasswordAction::run($user, $attempt('old-password'));
    expect(Hash::check('Brand-new-Passw0rd!x', (string) $user->refresh()->password))->toBeTrue();
});

it('rotates the remember token and signs the user out of other sessions when the password changes', function (): void {
    config()->set('session.driver', 'database');
    Schema::create('sessions', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->foreignId('user_id')->nullable();
        $table->longText('payload');
        $table->integer('last_activity');
    });
    $user = UserFactory::new()->create(['password' => Hash::make('old-password'), 'remember_token' => 'old-remember-token']);
    $other = UserFactory::new()->create();
    foreach ([['a', $user->id], ['b', $user->id], ['c', $other->id]] as [$id, $owner]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner, 'payload' => '', 'last_activity' => time()]);
    }
    session()->setId(str_repeat('a', 40));
    DB::table('sessions')->insert(['id' => session()->getId(), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    UpdatePasswordAction::run($user, new PasswordChangeData(password: 'Brand-new-Passw0rd!x', passwordConfirmation: 'Brand-new-Passw0rd!x', requireCurrentPassword: false));

    $token = (string) $user->refresh()->getRememberToken();
    expect($token)->not->toBe('old-remember-token')->and(strlen($token))->toBe(60)
        ->and(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())->toBe([session()->getId()])
        ->and(DB::table('sessions')->where('user_id', $other->id)->count())->toBe(1);
});

it('erases the stored password history for a user', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->password_history_enabled = true;
    $settings->save();
    $user = UserFactory::new()->create(['password' => Hash::make('old-password')]);
    $other = UserFactory::new()->create(['password' => Hash::make('other-password')]);
    $table = TableName::resolve('password_policy_password_histories');
    foreach ([$user, $user, $other] as $owner) {
        DB::table($table)->insert(['user_id' => $owner->id, 'password' => Hash::make(Str::random()), 'created_at' => now(), 'updated_at' => now()]);
    }

    expect(ErasePasswordHistoryAction::run($user))->toBe(2)
        ->and(DB::table($table)->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table($table)->where('user_id', $other->id)->count())->toBe(1);
});

it('exports and erases password history through Core\'s privacy registry', function (): void {
    $user = UserFactory::new()->create(['password' => Hash::make('old-password')]);
    $other = UserFactory::new()->create(['password' => Hash::make('other-password')]);
    $table = TableName::resolve('password_policy_password_histories');
    $hash = Hash::make('previous-password');
    foreach ([$user, $user, $other] as $owner) {
        DB::table($table)->insert(['user_id' => $owner->id, 'password' => $hash, 'created_at' => '2026-01-02 03:04:05', 'updated_at' => now()]);
    }
    $registry = resolve(PrivacySubjectRegistry::class);
    $subject = PrivacySubject::forModel($user);

    $section = $registry->export($subject)['password-policy']->data;
    $result = $registry->erase($subject, PrivacyErasureMode::Delete);

    expect($section)->toBe(['previous_passwords_kept' => 2, 'recorded_at' => ['2026-01-02 03:04:05', '2026-01-02 03:04:05']])
        ->and(json_encode($section))->not->toContain($hash)
        ->and($result->failures)->toBe([])
        ->and($result->receipts)->toHaveCount(1)
        ->and($result->receipts[0]->contributor)->toBe('password-policy')
        ->and($result->receipts[0]->mode)->toBe(PrivacyErasureMode::Delete)
        ->and($result->receipts[0]->affectedRecords)->toBe(2)
        ->and(DB::table($table)->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table($table)->where('user_id', $other->id)->count())->toBe(1)
        ->and($registry->export($subject))->not->toHaveKey('password-policy');
});

it('exports when password history was recorded without ever exporting the hashes', function (): void {
    $user = UserFactory::new()->create(['password' => Hash::make('old-password')]);
    $other = UserFactory::new()->create(['password' => Hash::make('other-password')]);
    $table = TableName::resolve('password_policy_password_histories');
    $hash = Hash::make('previous-password');
    DB::table($table)->insert(['user_id' => $user->id, 'password' => $hash, 'created_at' => '2026-01-02 03:04:05', 'updated_at' => now()]);
    DB::table($table)->insert(['user_id' => $other->id, 'password' => Hash::make('x'), 'created_at' => now(), 'updated_at' => now()]);

    $export = BuildPasswordHistoryPrivacyExportAction::run($user);

    expect($export)->toBe(['previous_passwords_kept' => 1, 'recorded_at' => ['2026-01-02 03:04:05']])
        ->and(json_encode($export))->not->toContain($hash)
        ->and(BuildPasswordHistoryPrivacyExportAction::run(UserFactory::new()->create()))->toBe([]);
});

it('schedules the expiry commands daily on one server', function (): void {
    $events = collect(resolve(Schedule::class)->events())
        ->map(static fn (Event $event): string => (string) $event->command);

    expect($events->contains(static fn (string $command): bool => str_contains($command, 'capell:password-policy:send-expiry-warnings')))->toBeTrue()
        ->and($events->contains(static fn (string $command): bool => str_contains($command, 'capell:password-policy:expire-stale')))->toBeTrue();
});

it('turns breach checks on by default for a new install', function (): void {
    expect($this->migratedCompromisedChecksDefault)->toBeTrue();
});

it('exports a missing password history timestamp as null', function (): void {
    $user = UserFactory::new()->create();
    DB::table(TableName::resolve('password_policy_password_histories'))->insert([
        'user_id' => $user->id, 'password' => Hash::make('previous'), 'created_at' => null, 'updated_at' => null,
    ]);
    expect(BuildPasswordHistoryPrivacyExportAction::run($user))->toBe(['previous_passwords_kept' => 1, 'recorded_at' => [null]]);
});

it('records a password set through the forgot-password flow as a policy change', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->password_history_enabled = true;
    $settings->password_history_count = 5;
    $settings->force_change_enabled = true;
    $settings->compromised_password_checks_enabled = false;
    $settings->save();

    $user = UserFactory::new()->create([
        'password' => Hash::make('old-password'),
        'must_change_password' => true,
        'password_changed_at' => now()->subYears(2),
    ]);

    // Filament's reset page writes the hash itself, then fires the framework event.
    $user->forceFill(['password' => Hash::make('new-password')])->save();
    event(new PasswordReset($user));

    $user->refresh();
    $changedAt = $user->getAttribute('password_changed_at');

    expect((bool) $user->getAttribute('must_change_password'))->toBeFalse()
        ->and(is_string($changedAt) && CarbonImmutable::parse($changedAt)->isToday())->toBeTrue()
        ->and(DB::table(TableName::resolve('password_policy_password_histories'))->where('user_id', $user->getKey())->get())->toHaveCount(1)
        ->and(function () use ($user): void {
            UpdatePasswordAction::run($user, new PasswordChangeData(
                password: 'old-password',
                passwordConfirmation: 'old-password',
                currentPassword: 'new-password',
            ));
        })->toThrow(ValidationException::class);
});

it('applies the policy to the default password rule used by the reset page', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->minimum_password_length = 14;
    $settings->compromised_password_checks_enabled = false;
    $settings->save();

    expect(Validator::make(['password' => 'short1'], ['password' => [Password::default()]])->fails())->toBeTrue()
        ->and(Validator::make(['password' => 'a-long-enough-passphrase'], ['password' => [Password::default()]])->fails())->toBeFalse();
});
