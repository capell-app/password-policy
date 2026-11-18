<?php

declare(strict_types=1);

use Capell\Core\Database\Factories\UserFactory;
use Capell\PasswordPolicy\Actions\RequirePasswordChangeForAudienceAction;
use Capell\PasswordPolicy\Data\ResolvedPasswordPolicySettingsData;
use Capell\PasswordPolicy\Rules\PasswordPolicyRule;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Capell\PasswordPolicy\Support\ContextWords;
use Capell\PasswordPolicy\Support\PasswordPolicySettingsResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

/**
 * @param  array<string, mixed>  $values
 */
function frontendPolicySettings(array $values): void
{
    $settings = PasswordPolicySettings::instance();

    foreach ($values as $key => $value) {
        $settings->{$key} = $value;
    }

    $settings->save();
}

/**
 * @param  list<mixed>  $rules
 * @return list<string>
 */
function frontendPolicyErrors(mixed $password, array $rules): array
{
    return array_values(array_filter(
        Validator::make(['password' => $password], ['password' => $rules])->errors()->get('password'),
        is_string(...),
    ));
}

it('finds name, mailbox and site words of four or more characters', function (): void {
    $sources = ['Ada Lovelace', 'ada.lovelace@example.org', 'Northwind Studio'];

    expect(ContextWords::words($sources))->toBe(['lovelace', 'northwind', 'studio'])
        ->and(ContextWords::containedIn('MyLOVELACE-2026!', $sources))->toBe('lovelace')
        ->and(ContextWords::containedIn('correct horse battery staple', $sources))->toBeNull()
        ->and(ContextWords::containedIn('example-domain-password', ['someone@example.org']))->toBeNull();
});

it('does not match a context word buried inside a longer word', function (): void {
    expect(ContextWords::containedIn('bookmarks-on-the-shelf', ['Mark Rose']))->toBeNull()
        ->and(ContextWords::containedIn('information-desk-lamp', ['info@example.org']))->toBeNull()
        ->and(ContextWords::containedIn('mark2026', ['Mark Rose']))->toBe('mark')
        ->and(ContextWords::containedIn('rosebush-garden', ['Mark Rose']))->toBeNull()
        ->and(ContextWords::containedIn('i-love-mark!', ['Mark Rose']))->toBe('mark');
});

it('ignores the framework default application name', function (): void {
    config(['app.name' => 'Laravel']);
    frontendPolicySettings(['block_context_words' => true, 'compromised_password_checks_enabled' => false]);

    expect(frontendPolicyErrors('laravel-artisan-friends', [PasswordPolicyRule::forUser()]))->toBe([]);
});

it('refuses site audiences when permission teams are off', function (): void {
    config(['permission.teams' => false]);

    expect(fn (): array => RequirePasswordChangeForAudienceAction::run(null, 1))->toThrow(InvalidArgumentException::class)
        ->and(Artisan::call('capell:password-policy:require-change', ['--site' => '1']))->toBe(1);
});

it('rejects passwords built from the person or the site only when the context check is on', function (): void {
    config(['app.name' => 'Northwind']);
    $user = UserFactory::new()->create(['name' => 'Grace Hopper', 'email' => 'grace.hopper@example.org']);

    frontendPolicySettings(['block_context_words' => true, 'compromised_password_checks_enabled' => false]);

    expect(frontendPolicyErrors('hopper-is-my-password', [PasswordPolicyRule::forUser($user)]))
        ->toBe([__('capell-password-policy::validation.password_context')])
        ->and(frontendPolicyErrors('northwind-forever-123', [PasswordPolicyRule::forUser()]))
        ->toBe([__('capell-password-policy::validation.password_context')])
        ->and(frontendPolicyErrors('quiet orchard lantern', [PasswordPolicyRule::forUser($user)]))->toBe([]);

    frontendPolicySettings(['block_context_words' => false]);

    expect(frontendPolicyErrors('hopper-is-my-password', [PasswordPolicyRule::forUser($user)]))->toBe([]);
});

it('checks the name and email typed into a registration form before the account exists', function (): void {
    frontendPolicySettings(['block_context_words' => true, 'compromised_password_checks_enabled' => false]);

    $rule = PasswordPolicyRule::forUser()->withContextWords(['Margaret Hamilton', 'mhamilton@example.org', null]);

    expect(frontendPolicyErrors('hamilton-rocket-1969', [$rule]))->toBe([__('capell-password-policy::validation.password_context')])
        ->and(frontendPolicyErrors('mhamilton-rocket', [$rule]))->toBe([__('capell-password-policy::validation.password_context')]);
});

it('enforces a maximum length that never drops below 64 characters', function (): void {
    frontendPolicySettings(['maximum_password_length' => 20, 'minimum_password_length' => 8, 'compromised_password_checks_enabled' => false]);

    $settings = resolve(PasswordPolicySettingsResolver::class)->settings();

    expect($settings->maximumPasswordLength)->toBe(ResolvedPasswordPolicySettingsData::MINIMUM_ALLOWED_MAXIMUM_LENGTH)
        ->and(frontendPolicyErrors(str_repeat('a', 64), [PasswordPolicyRule::forUser()]))->toBe([])
        ->and(frontendPolicyErrors(str_repeat('a', 65), [PasswordPolicyRule::forUser()]))
        ->toBe([__('capell-password-policy::validation.password_max', ['max' => 64])]);
});

it('makes Laravel password defaults follow the policy', function (): void {
    frontendPolicySettings([
        'minimum_password_length' => 14,
        'require_numbers' => true,
        'compromised_password_checks_enabled' => false,
    ]);

    expect(frontendPolicyErrors('short1', [Password::default()]))->not->toBe([])
        ->and(frontendPolicyErrors('fourteen-letters', [Password::default()]))->not->toBe([])
        ->and(frontendPolicyErrors('fourteen-chars-9', [Password::default()]))->toBe([]);
});

it('lists only the rules the policy enforces in the strength meter', function (): void {
    frontendPolicySettings(['minimum_password_length' => 12, 'require_mixed_case' => false, 'require_numbers' => true, 'require_symbols' => false]);

    $html = Blade::render('<x-capell-password-policy::password-strength-meter input="#password" />');

    expect($html)
        ->toContain(__('capell-password-policy::strength.requirement_min', ['min' => 12]))
        ->toContain(__('capell-password-policy::strength.requirement_numbers'))
        ->not->toContain(__('capell-password-policy::strength.requirement_mixed'))
        ->not->toContain(__('capell-password-policy::strength.requirement_symbols'))
        ->toContain('aria-live="polite"')
        ->toContain('#password');
});

it('marks users by role, by site or by both, and skips users the caller may not edit', function (): void {
    config(['permission.teams' => true]);
    $editor = Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    $author = Role::query()->create(['name' => 'author', 'guard_name' => 'web']);
    [$siteOneEditor, $siteTwoEditor, $siteOneAuthor, $outsider] = UserFactory::new()->count(4)->create(['must_change_password' => false])->all();

    frontendPolicyAssignRole($siteOneEditor, $editor, 1);
    frontendPolicyAssignRole($siteTwoEditor, $editor, 2);
    frontendPolicyAssignRole($siteOneAuthor, $author, 1);

    $marked = static fn (): array => UserFactory::new()->modelName()::query()->where('must_change_password', true)->orderBy('id')->pluck('id')->all();

    expect(RequirePasswordChangeForAudienceAction::run('editor', 1, dryRun: true))->toBe(['marked' => 1, 'skipped' => 0])
        ->and($marked())->toBe([]);

    expect(RequirePasswordChangeForAudienceAction::run(null, 1, canMark: static fn (Model $user): bool => $user->is($siteOneEditor)))
        ->toBe(['marked' => 1, 'skipped' => 1])
        ->and($marked())->toBe([$siteOneEditor->getKey()]);

    expect(RequirePasswordChangeForAudienceAction::run('editor', null))->toBe(['marked' => 2, 'skipped' => 0])
        ->and($marked())->toBe([$siteOneEditor->getKey(), $siteTwoEditor->getKey()])
        ->and($outsider->refresh()->getAttribute('must_change_password'))->toBeFalsy();

    expect(fn (): array => RequirePasswordChangeForAudienceAction::run(null, null))->toThrow(InvalidArgumentException::class);
});

it('accepts a role or site scope on the require-change command and rejects mixed scopes', function (): void {
    config(['permission.teams' => true]);
    $editor = Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    $user = UserFactory::new()->create(['must_change_password' => false]);
    frontendPolicyAssignRole($user, $editor, 3);

    expect(Artisan::call('capell:password-policy:require-change', ['--role' => 'editor', '--all' => true]))->toBe(1)
        ->and(Artisan::call('capell:password-policy:require-change', ['--site' => 'three']))->toBe(1)
        ->and(Artisan::call('capell:password-policy:require-change', ['--role' => 'editor', '--site' => '3']))->toBe(0)
        ->and($user->refresh()->getAttribute('must_change_password'))->toBeTruthy();
});

function frontendPolicyAssignRole(Model $user, Model $role, int $siteId): void
{
    $config = static function (string $key, string $default): string {
        $value = config($key);

        return is_string($value) && $value !== '' ? $value : $default;
    };

    DB::table($config('permission.table_names.model_has_roles', 'model_has_roles'))->insert([
        'role_id' => $role->getKey(),
        'model_type' => $user->getMorphClass(),
        $config('permission.column_names.model_morph_key', 'model_id') => $user->getKey(),
        $config('permission.column_names.team_foreign_key', 'team_id') => $siteId,
    ]);
}
