<?php

declare(strict_types=1);

use BezhanSalleh\FilamentShield\Support\Utils;
use Capell\Admin\Actions\AssignPermissionsToRole;
use Capell\Admin\Contracts\Bridges\UserResourceBridge;
use Capell\Admin\Contracts\Extenders\AdminPanelExtender;
use Capell\Admin\Data\Bridges\AdminBridgeContextData;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Filament\Pages\SettingsPage;
use Capell\Admin\Filament\Resources\Users\Pages\EditUser;
use Capell\Admin\Filament\Resources\Users\Pages\ListUsers;
use Capell\Admin\Filament\Widgets\Extensions\InstalledExtensionsFilamentWidget;
use Capell\Admin\Support\Bridges\AdminBridgeRegistrar;
use Capell\Admin\Support\CapellAdminManager;
use Capell\Admin\Support\Extensions\ExtensionManagementSurfaceRegistry;
use Capell\Core\Database\Factories\UserFactory;
use Capell\Core\Support\Settings\SettingsSchemaRegistry;
use Capell\PasswordPolicy\Actions\MarkUserForPasswordChangeAction;
use Capell\PasswordPolicy\Bridges\PasswordPolicyAdminBridge;
use Capell\PasswordPolicy\Console\Commands\ExpireStalePasswordsCommand;
use Capell\PasswordPolicy\Console\Commands\PasswordPolicyDoctorCommand;
use Capell\PasswordPolicy\Console\Commands\PrunePasswordHistoryCommand;
use Capell\PasswordPolicy\Console\Commands\RequirePasswordChangeCommand;
use Capell\PasswordPolicy\Console\Commands\SendExpiryWarningsCommand;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyPanelExtender;
use Capell\PasswordPolicy\Filament\Extenders\PasswordPolicyUserResourceBridge;
use Capell\PasswordPolicy\Filament\Pages\ForcedPasswordChangePage;
use Capell\PasswordPolicy\Filament\Pages\PasswordPolicySettingsPage;
use Capell\PasswordPolicy\Notifications\PasswordExpiryWarningNotification;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Capell\Tests\Fixtures\Policies\UserPolicy;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Capell\Tests\Support\Concerns\UsesIsolatedMigrationDatabase;
use Capell\Tests\Support\LegacyAdminBridgeFallbackHost;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

use function Pest\Laravel\get;

use Spatie\LaravelPackageTools\Package;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

// The installation scenario removes policy columns before running the timestamp-backfill migration.
uses(UsesIsolatedMigrationDatabase::class);

uses(CreatesAdminUser::class)->group('password-policy');

beforeEach(function (): void {
    Permission::create(['name' => 'View:SettingsPage', 'guard_name' => 'web']);
    AssignPermissionsToRole::run(pages: [PasswordPolicySettingsPage::class]);
    test()->actingAsAdmin();
    $adminUser = auth()->user();

    throw_if($adminUser === null, RuntimeException::class, 'Expected password policy admin user to be authenticated.');

    $adminUser->givePermissionTo('View:SettingsPage');
    $adminUser->givePermissionTo('View:PasswordPolicySettingsPage');
});

function invokePasswordPolicyProviderMethod(object $provider, string $method): void
{
    $reflection = new ReflectionMethod($provider, $method);
    $reflection->invoke($provider);
}

function resetPasswordPolicyAdminBridgeState(): void
{
    app()->forgetInstance(CapellAdminManager::class);
    app()->forgetInstance(ExtensionManagementSurfaceRegistry::class);
    CapellAdmin::clearResolvedInstance(CapellAdminManager::class);
    CapellAdmin::clearAdminSurfaceContributions();
}

it('keeps package settings out of the global settings page', function (): void {
    $registry = resolve(SettingsSchemaRegistry::class);

    if (! method_exists($registry, 'getFirstPartyGroups')) {
        test()->markTestSkipped('This Capell Core checkout does not expose first-party settings groups.');
    }

    expect($registry->getFirstPartyGroups())->not->toContain('password_policy');

    get(SettingsPage::getUrl())
        ->assertSuccessful()
        ->assertDontSeeHtml('password_expiry_enabled');
});

it('declares its installable database migrations', function (): void {
    $package = new Package;

    new PasswordPolicyServiceProvider(app())->configurePackage($package);

    expect($package->migrationFileNames)->toBe([
        '2026_05_10_190863_01_add_password_policy_columns_to_users_table',
        '2026_05_10_190863_02_create_password_policy_password_histories_table',
        '2026_07_08_000001_add_password_policy_notification_timestamps_to_users_table',
        '2026_12_30_000010_index_the_columns_password_policy_looks_up',
    ]);
});

it('requires the generated page permission to access password policy settings', function (): void {
    Role::findOrCreate(Utils::getPanelUserRoleName(), 'web');
    $adminUser = UserFactory::new()->create();
    $adminUser->assignRole(Utils::getPanelUserRoleName());

    test()->actingAs($adminUser);

    expect(PasswordPolicySettingsPage::canAccess())->toBeFalse();
    get(PasswordPolicySettingsPage::getUrl())->assertForbidden();

    $adminUser->givePermissionTo('View:PasswordPolicySettingsPage');

    expect(PasswordPolicySettingsPage::canAccess())->toBeTrue();
    get(PasswordPolicySettingsPage::getUrl())->assertSuccessful();
});

it('declares its password policy console commands', function (): void {
    $package = new Package;

    new PasswordPolicyServiceProvider(app())->configurePackage($package);

    expect($package->commands)->toContain(
        ExpireStalePasswordsCommand::class,
        PasswordPolicyDoctorCommand::class,
        PrunePasswordHistoryCommand::class,
        RequirePasswordChangeCommand::class,
        SendExpiryWarningsCommand::class,
    );
});

it('backfills password change timestamps for existing users when installing columns', function (): void {
    Schema::table('users', function (Blueprint $table): void {
        if (Schema::hasColumn('users', 'must_change_password')) {
            $table->dropColumn('must_change_password');
        }

        if (Schema::hasColumn('users', 'password_changed_at')) {
            $table->dropIndex('users_password_changed_at_lookup');
            $table->dropColumn('password_changed_at');
        }
    });

    $user = UserFactory::new()->create();
    $migration = require __DIR__ . '/../../database/migrations/2026_05_10_190863_01_add_password_policy_columns_to_users_table.php';
    $migration->up();

    expect($user->refresh()->getAttribute('password_changed_at'))->not->toBeNull()
        ->and((bool) $user->getAttribute('must_change_password'))->toBeFalse();
});

it('registers password policy settings as an extension management surface', function (): void {
    resetPasswordPolicyAdminBridgeState();
    invokePasswordPolicyProviderMethod(new PasswordPolicyServiceProvider(app()), 'registerAdminSurface');

    $settingsSurfaces = resolve(ExtensionManagementSurfaceRegistry::class)
        ->surfacesForPackage(PasswordPolicyServiceProvider::$packageName);

    expect($settingsSurfaces[0]->settingsGroup ?? null)->toBe('password_policy');
});

it('registers the current password policy admin bridge surface', function (): void {
    resetPasswordPolicyAdminBridgeState();

    (new PasswordPolicyAdminBridge)->register(
        resolve(AdminBridgeRegistrar::class),
        AdminBridgeContextData::forPackage(PasswordPolicyServiceProvider::$packageName),
    );

    $settingsSurfaces = resolve(ExtensionManagementSurfaceRegistry::class)
        ->surfacesForPackage(PasswordPolicyServiceProvider::$packageName);

    $passwordPolicyBridges = collect(app()->tagged(UserResourceBridge::TAG))
        ->filter(
            static fn (object $bridge): bool => $bridge instanceof PasswordPolicyUserResourceBridge,
        );

    expect($settingsSurfaces[0]->settingsGroup ?? null)
        ->toBe('password_policy')
        ->and(CapellAdmin::getAdminSurfaceRegistry()->pages())->toContain(ForcedPasswordChangePage::class)
        ->and(CapellAdmin::getAdminSurfaceRegistry()->panelExtenders())->toContain(PasswordPolicyPanelExtender::class)
        ->and($passwordPolicyBridges)->toHaveCount(1);
});

it('opens password policy settings from the extensions page action modal', function (): void {
    Permission::create(['name' => 'View:ExtensionsPage', 'guard_name' => 'web']);
    $adminUser = auth()->user();

    throw_if($adminUser === null, RuntimeException::class, 'Expected password policy admin user to be authenticated.');

    $adminUser->givePermissionTo('View:ExtensionsPage');

    resetPasswordPolicyAdminBridgeState();
    invokePasswordPolicyProviderMethod(new PasswordPolicyServiceProvider(app()), 'registerAdminSurface');

    Livewire::test(InstalledExtensionsFilamentWidget::class)
        ->assertSuccessful()
        ->mountTableAction('manageExtension', PasswordPolicyServiceProvider::$packageName);

    $settingsSurfaces = resolve(ExtensionManagementSurfaceRegistry::class)
        ->surfacesForPackage(PasswordPolicyServiceProvider::$packageName);

    expect($settingsSurfaces)->not->toBeEmpty();

    expect($settingsSurfaces[0]->settingsGroup)
        ->toBe('password_policy')
        ->and($settingsSurfaces[0]->label)
        ->toBe('capell-password-policy::settings.title');
});

it('keeps the legacy admin fallback when the bridge host is unavailable', function (): void {
    $host = new LegacyAdminBridgeFallbackHost;
    CapellAdmin::swap($host);

    try {
        invokePasswordPolicyProviderMethod(new PasswordPolicyServiceProvider(app()), 'registerAdminSurface');

        $adminPanelExtenders = collect(app()->tagged(AdminPanelExtender::TAG))
            ->map(fn (object $extender): string => $extender::class);
        $passwordPolicyBridges = collect(app()->tagged(UserResourceBridge::TAG))
            ->filter(
                static fn (object $bridge): bool => $bridge instanceof PasswordPolicyUserResourceBridge,
            );

        expect($host->extensionPages[PasswordPolicyServiceProvider::$packageName] ?? [])
            ->toBe([])
            ->and(collect($host->surfaceContributions)->pluck('class'))->toContain(ForcedPasswordChangePage::class)
            ->and($adminPanelExtenders)->toContain(PasswordPolicyPanelExtender::class)
            ->and($passwordPolicyBridges)->toHaveCount(1);
    } finally {
        app()->forgetInstance(CapellAdminManager::class);
        CapellAdmin::clearResolvedInstance(CapellAdminManager::class);
    }
});

it('saves password security settings from the package settings page', function (): void {
    Livewire::test(PasswordPolicySettingsPage::class)
        ->assertSuccessful()
        ->fillForm([
            'password_expiry_enabled' => true,
            'password_expiry_days' => 45,
            'password_expiry_warning_notifications_enabled' => true,
            'password_expiry_warning_days' => 10,
            'force_change_enabled' => true,
            'minimum_password_length' => 12,
            'require_mixed_case' => true,
            'require_numbers' => true,
            'require_symbols' => true,
            'compromised_password_checks_enabled' => true,
            'password_history_enabled' => true,
            'password_history_count' => 6,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = PasswordPolicySettings::instance();

    expect($settings->password_expiry_enabled)->toBeTrue()
        ->and($settings->password_expiry_days)->toBe(45)
        ->and($settings->password_expiry_warning_notifications_enabled)->toBeTrue()
        ->and($settings->password_expiry_warning_days)->toBe(10)
        ->and($settings->force_change_enabled)->toBeTrue()
        ->and($settings->minimum_password_length)->toBe(12)
        ->and($settings->require_mixed_case)->toBeTrue()
        ->and($settings->require_numbers)->toBeTrue()
        ->and($settings->require_symbols)->toBeTrue()
        ->and($settings->compromised_password_checks_enabled)->toBeTrue()
        ->and($settings->password_history_enabled)->toBeTrue()
        ->and($settings->password_history_count)->toBe(6);
});

it('redirects flagged admin users to the forced password change page', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->save();

    MarkUserForPasswordChangeAction::run(auth()->user());

    get('/admin')
        ->assertRedirect(ForcedPasswordChangePage::getUrl());
});

it('uses the package history policy when admin users are edited with passwords', function (): void {
    if (! interface_exists(UserResourceBridge::class)) {
        test()->markTestSkipped('Capell Admin user resource bridge is not available in this checkout.');
    }

    $settings = PasswordPolicySettings::instance();
    $settings->password_history_enabled = true;
    $settings->password_history_count = 5;
    $settings->save();

    $user = UserFactory::new()->create([
        'password' => Hash::make('old-password'),
        'password_changed_at' => null,
        'must_change_password' => true,
    ]);

    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->fillForm([
            'name' => $user->getAttribute('name'),
            'email' => $user->getAttribute('email'),
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
            'roles' => [],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();

    expect(Hash::check('new-password', (string) $user->getAttribute('password')))->toBeTrue()
        ->and($user->getAttribute('password_changed_at'))->not->toBeNull()
        ->and((bool) $user->getAttribute('must_change_password'))->toBeFalse();

    $historyHashes = DB::table('password_policy_password_histories')
        ->where('user_id', $user->getKey())
        ->pluck('password');

    expect($historyHashes)->toHaveCount(1)
        ->and(Hash::check('old-password', (string) $historyHashes->first()))->toBeTrue();

    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->fillForm([
            'name' => $user->getAttribute('name'),
            'email' => $user->getAttribute('email'),
            'password' => 'old-password',
            'password_confirmation' => 'old-password',
            'roles' => [],
        ])
        ->call('save')
        ->assertHasErrors(['password']);
});

it('lists expired passwords and requires a change from the users list', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->password_expiry_enabled = true;
    $settings->password_expiry_days = 30;
    $settings->save();

    $expired = UserFactory::new()->create(['must_change_password' => false, 'password_changed_at' => now()->subDays(60)]);
    $recent = UserFactory::new()->create(['must_change_password' => false, 'password_changed_at' => now()->subDays(10)]);
    $neverChanged = UserFactory::new()->create(['must_change_password' => false, 'password_changed_at' => null]);

    Livewire::test(ListUsers::class)
        ->filterTable('password_policy_expired')
        ->assertCanSeeTableRecords([$expired])
        ->assertCanNotSeeTableRecords([$recent, $neverChanged])
        ->callTableAction('require_password_change', $expired)
        ->resetTableFilters()
        ->filterTable('password_policy_missing_password_changed_at')
        ->assertCanSeeTableRecords([$neverChanged])
        ->assertCanNotSeeTableRecords([$expired, $recent])
        ->resetTableFilters()
        ->filterTable('must_change_password', true)
        ->assertCanSeeTableRecords([$expired])
        ->assertCanNotSeeTableRecords([$recent, $neverChanged]);

    expect((bool) $expired->refresh()->getAttribute('must_change_password'))->toBeTrue()
        ->and((bool) $recent->refresh()->getAttribute('must_change_password'))->toBeFalse();
});

it('requires user edit authorization before forcing password changes from table actions', function (): void {
    Gate::policy(config('auth.providers.users.model'), UserPolicy::class);

    foreach (['view_user', 'view_any_user', 'update_user'] as $permissionName) {
        Permission::findOrCreate($permissionName);
    }

    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->save();

    $targetUser = UserFactory::new()->create([
        'must_change_password' => false,
        'password_changed_at' => now(),
    ]);

    $viewer = test()->createUserWithPermission(['view_user', 'view_any_user']);
    test()->actingAs($viewer);

    $action = resolve(PasswordPolicyUserResourceBridge::class)->recordActions()[0]->record($targetUser);
    $requireChange = $action->getActionFunction();
    throw_unless($requireChange instanceof Closure, LogicException::class);

    expect($action->isVisible())->toBeFalse()
        ->and(fn (): mixed => $requireChange($targetUser))->toThrow(AuthorizationException::class)
        ->and((bool) $targetUser->refresh()->getAttribute('must_change_password'))->toBeFalse();

    $viewer->givePermissionTo('update_user');

    $requireChange($targetUser);

    expect($action->isVisible())->toBeTrue()
        ->and((bool) $targetUser->refresh()->getAttribute('must_change_password'))->toBeTrue();
});

it('marks everyone it may from a mixed selection, and names the people it left alone', function (): void {
    Gate::policy(config()->string('auth.providers.users.model'), UserPolicy::class);
    $permissions = ['view_user', 'view_any_user', 'update_user'];
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission);
    }

    test()->actingAs(test()->createUserWithPermission($permissions));
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->save();

    $people = collect(['First Person', 'Kept Person', 'Last Person'])
        ->map(static fn (string $name): Model => UserFactory::new()->create(['name' => $name, 'must_change_password' => false]));
    Gate::before(static fn (mixed $user, string $ability, array $arguments): ?bool => $ability === 'update'
        && ($arguments[0] ?? null) instanceof Model && $arguments[0]->getAttribute('name') === 'Kept Person' ? false : null);

    $bulkAction = resolve(PasswordPolicyUserResourceBridge::class)->toolbarActions()[0];
    $markPeople = $bulkAction->getActionFunction();
    throw_unless($markPeople instanceof Closure, LogicException::class);
    $markPeople($people);

    expect($people->map(static fn (Model $person): bool => (bool) $person->refresh()->getAttribute('must_change_password'))->all())->toBe([true, false, true]);

    Notification::assertNotified(
        Notification::make()
            ->warning()
            ->title('2 people must change their password when they next sign in.')
            ->body('Not changed, because you may not edit them: Kept Person.'),
    );
});

it('hides force-change table actions when force-change enforcement is disabled', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = false;
    $settings->save();

    $extender = resolve(PasswordPolicyUserResourceBridge::class);

    expect($extender->recordActions())->toBe([])
        ->and($extender->toolbarActions())->toBe([]);

    $settings->force_change_enabled = true;
    $settings->save();

    expect($extender->recordActions())->not->toBe([])
        ->and($extender->toolbarActions())->not->toBe([]);
});

it('renders the forced password change page through Filament', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->save();

    MarkUserForPasswordChangeAction::run(auth()->user());

    Livewire::test(ForcedPasswordChangePage::class)
        ->assertSuccessful()
        ->assertSee(__('capell-password-policy::password_change.description'));
});

it('lets a person change their own password before it runs out, from the link in the warning', function (): void {
    $person = auth()->user();

    throw_unless($person instanceof User, RuntimeException::class, 'Expected password policy admin user to be a user model.');

    $person->forceFill(['password' => Hash::make('current-password'), 'must_change_password' => false])->save();
    $mail = new PasswordExpiryWarningNotification(CarbonImmutable::now()->addDays(3), 3)->toMail($person);

    expect($mail->actionUrl)->toBe(ForcedPasswordChangePage::getUrl())
        ->and($mail->actionText)->toBe('Change my password');

    Livewire::test(ForcedPasswordChangePage::class)
        ->assertSuccessful()
        ->assertSee(__('capell-password-policy::password_change.description_own_choice'))
        ->assertDontSee(__('capell-password-policy::password_change.description'))
        ->fillForm(['current_password' => 'current-password', 'password' => 'changed-password', 'password_confirmation' => 'changed-password'])
        ->call('updatePassword')
        ->assertHasNoErrors();

    expect(Hash::check('changed-password', $person->refresh()->getAuthPassword()))->toBeTrue();
});

it('redirects to the current panel URL after a forced password change', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->save();

    $adminUser = auth()->user();

    throw_unless($adminUser instanceof Model, RuntimeException::class, 'Expected password policy admin user to be a model.');

    $adminUser->forceFill([
        'password' => Hash::make('current-password'),
        'must_change_password' => true,
    ])->save();

    Livewire::test(ForcedPasswordChangePage::class)
        ->fillForm([
            'current_password' => 'current-password',
            'password' => 'changed-password',
            'password_confirmation' => 'changed-password',
        ])
        ->call('updatePassword')
        ->assertRedirect(Filament::getCurrentPanel()?->getUrl() ?? url('/admin'));
});

// Red before: the session kept the old password's hash, so the next admin page signed the person out.
it('keeps a person signed in after a forced password change', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->save();

    $adminUser = auth()->user();

    throw_unless($adminUser instanceof User, RuntimeException::class, 'Expected password policy admin user to be a user model.');

    $adminUser->forceFill([
        'password' => Hash::make('current-password'),
        'must_change_password' => true,
    ])->save();
    session()->put('password_hash_web', $adminUser->getAuthPassword());

    Livewire::test(ForcedPasswordChangePage::class)
        ->fillForm([
            'current_password' => 'current-password',
            'password' => 'changed-password',
            'password_confirmation' => 'changed-password',
        ])
        ->call('updatePassword')
        ->assertHasNoErrors();

    $nextPage = Request::create('/admin');
    $nextPage->setLaravelSession(resolve('session.store'));
    $nextPage->setUserResolver(static fn (): ?User => $adminUser->fresh());

    $response = resolve(AuthenticateSession::class)->handle($nextPage, static fn (): Response => new Response('signed in'));

    assert($response instanceof Response);

    expect($response->getContent())->toBe('signed in');
});

it('does not promote mock password policy captures as marketplace screenshots', function (): void {
    /** @var array{marketplace: array{screenshots: list<array{path: string}>}} $manifest */
    $manifest = json_decode((string) file_get_contents(__DIR__ . '/../../capell.json'), true, 512, JSON_THROW_ON_ERROR);

    $paths = collect($manifest['marketplace']['screenshots'])
        ->map(static fn (array $screenshot): string => $screenshot['path'])
        ->all();

    expect($paths)->toBe([
        'docs/screenshots/password-policy-close-up.webp',
        'docs/assets/marketplace/extension-card.jpg',
        'docs/screenshots/password-policy-settings.png',
        'docs/screenshots/password-policy-settings-dark.png',
        'docs/screenshots/forced-password-change.png',
        'docs/screenshots/forced-password-change-dark.png',
        'docs/screenshots/user-password-policy-columns.png',
        'docs/screenshots/user-password-policy-columns-dark.png',
    ]);

    foreach ($paths as $path) {
        expect(is_file(__DIR__ . '/../../' . $path))->toBeTrue();
    }
});

it('fills the NIST recommendations into the settings form without saving them', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->minimum_password_length = 10;
    $settings->require_symbols = true;
    $settings->password_expiry_enabled = true;
    $settings->save();

    Livewire::test(PasswordPolicySettingsPage::class)
        ->callAction('apply_nist_recommendations')
        ->assertNotified(__('capell-password-policy::settings.apply_nist_applied'))
        ->assertSchemaStateSet(PasswordPolicySettingsPage::NIST_RECOMMENDATIONS);

    expect(PasswordPolicySettings::instance()->minimum_password_length)->toBe(10);

    Livewire::test(PasswordPolicySettingsPage::class)
        ->callAction('apply_nist_recommendations')
        ->call('save')
        ->assertHasNoFormErrors();

    $saved = PasswordPolicySettings::instance();

    expect($saved->minimum_password_length)->toBe(15)
        ->and($saved->require_symbols)->toBeFalse()
        ->and($saved->password_expiry_enabled)->toBeFalse()
        ->and($saved->block_context_words)->toBeTrue();
});

it('requires a password change for everyone holding a role from the settings page', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->save();

    $role = Role::create(['name' => 'contributor', 'guard_name' => 'web']);
    $member = UserFactory::new()->create(['must_change_password' => false]);
    $other = UserFactory::new()->create(['must_change_password' => false]);
    $member->assignRole($role);

    Livewire::test(PasswordPolicySettingsPage::class)
        ->callAction('require_change_for_audience', data: ['role' => 'contributor'])
        ->assertHasNoActionErrors()
        ->assertNotified(__('capell-password-policy::settings.require_change_for_audience_done', ['marked' => 1, 'skipped' => 0]));

    expect((bool) $member->refresh()->getAttribute('must_change_password'))->toBeTrue()
        ->and((bool) $other->refresh()->getAttribute('must_change_password'))->toBeFalse();
});

it('says that nobody was changed when the group is empty or may not be edited', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->save();
    Role::create(['name' => 'contributor', 'guard_name' => 'web']);

    Livewire::test(PasswordPolicySettingsPage::class)
        ->callAction('require_change_for_audience', data: ['role' => 'contributor'])
        ->assertHasNoActionErrors()
        ->assertNotified(__('capell-password-policy::settings.require_change_for_audience_nobody'));
});

it('offers the filter for expired passwords only while passwords expire', function (): void {
    $visible = static fn (): bool => collect(resolve(PasswordPolicyUserResourceBridge::class)->filters())
        ->first(static fn (BaseFilter $filter): bool => $filter->getName() === 'password_policy_expired')
        ?->isVisible() ?? false;
    $settings = PasswordPolicySettings::instance();
    $settings->password_expiry_enabled = false;
    $settings->save();

    expect($visible())->toBeFalse();

    $settings->password_expiry_enabled = true;
    $settings->save();

    expect($visible())->toBeTrue();
});

it('hides the group require-change action until force change is enabled', function (): void {
    Livewire::test(PasswordPolicySettingsPage::class)
        ->assertActionHidden('require_change_for_audience')
        ->assertActionVisible('apply_nist_recommendations');
});

it('shows the policy strength meter under the new password on the forced change page', function (): void {
    $settings = PasswordPolicySettings::instance();
    $settings->force_change_enabled = true;
    $settings->minimum_password_length = 13;
    $settings->save();

    MarkUserForPasswordChangeAction::run(auth()->user());

    Livewire::test(ForcedPasswordChangePage::class)
        ->assertSuccessful()
        ->assertSee(__('capell-password-policy::strength.requirement_min', ['min' => 13]))
        ->assertSeeHtml('data-capell-password-policy-input="new"');
});
