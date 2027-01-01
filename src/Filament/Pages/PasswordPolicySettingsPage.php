<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Filament\Pages;

use BackedEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\Concerns\HasCapellPageShield;
use Capell\Admin\Filament\Resources\Users\UserResource;
use Capell\Admin\Support\Permissions\CapellAbility;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\PasswordPolicy\Actions\RequirePasswordChangeForAudienceAction;
use Capell\PasswordPolicy\Filament\Settings\PasswordPolicySettingsSchema;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Capell\PasswordPolicy\Support\PasswordPolicySettingsResolver;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Override;
use Spatie\Permission\PermissionRegistrar;

class PasswordPolicySettingsPage extends SettingsPage
{
    use HasCapellPageShield;

    public const string VIEW_PERMISSION = 'View:PasswordPolicySettingsPage';

    /**
     * NIST SP 800-63B: long passwords, no composition rules, breach and context checks, and no periodic expiry.
     * Password reuse settings are left as they are.
     */
    public const array NIST_RECOMMENDATIONS = [
        'minimum_password_length' => 15,
        'maximum_password_length' => 128,
        'require_mixed_case' => false,
        'require_numbers' => false,
        'require_symbols' => false,
        'compromised_password_checks_enabled' => true,
        'block_context_words' => true,
        'password_expiry_enabled' => false,
        'password_expiry_warning_notifications_enabled' => false,
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string $settings = PasswordPolicySettings::class;

    protected static ?string $slug = 'password-policy/settings';

    protected static ?int $navigationSort = 93;

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-password-policy::settings.title');
    }

    #[Override]
    public static function canAccess(): bool
    {
        return config('capell-password-policy.enabled', true) === true
            && CapellCore::isPackageEnabled(PasswordPolicyServiceProvider::$packageName)
            && CapellAbility::allows(self::VIEW_PERMISSION);
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        return NavigationGroupEnum::Users;
    }

    /** @return array{section: string, about: string} how Capell's Settings screen lists this screen */
    public static function settingsScreen(): array
    {
        return ['section' => 'people', 'about' => (string) __('capell-password-policy::settings.settings_screen_about')];
    }

    #[Override]
    public function getTitle(): string|Htmlable
    {
        return __('capell-password-policy::settings.title');
    }

    #[Override]
    public function form(Schema $schema): Schema
    {
        return $schema->components(PasswordPolicySettingsSchema::make($schema));
    }

    /**
     * @return array<Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('apply_nist_recommendations')
                ->label(__('capell-password-policy::settings.apply_nist'))
                ->icon(Heroicon::OutlinedShieldCheck)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('capell-password-policy::settings.apply_nist_description'))
                ->action(function (): void {
                    $this->form->fill([...($this->data ?? []), ...self::NIST_RECOMMENDATIONS]);

                    Notification::make()
                        ->title(__('capell-password-policy::settings.apply_nist_applied'))
                        ->success()
                        ->send();
                }),
            Action::make('require_change_for_audience')
                ->label(__('capell-password-policy::settings.require_change_for_audience'))
                ->icon(Heroicon::OutlinedUserGroup)
                ->color('gray')
                ->visible(fn (): bool => $this->canRequirePasswordChange())
                ->modalDescription(__('capell-password-policy::settings.require_change_for_audience_description'))
                ->schema([
                    Select::make('role')
                        ->label(__('capell-password-policy::settings.require_change_role'))
                        ->options(fn (): array => resolve(PermissionRegistrar::class)->getRoleClass()::query()->orderBy('name')->pluck('name', 'name')->all())
                        ->searchable()
                        ->requiredWithout('site'),
                    Select::make('site')
                        ->label(__('capell-password-policy::settings.require_change_site'))
                        ->options(fn (): array => SiteAccess::current()->query(Site::class)->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->visible(RequirePasswordChangeForAudienceAction::sitesAreSupported())
                        ->requiredWithout('role'),
                ])
                ->action(function (array $data): void {
                    throw_unless($this->canRequirePasswordChange(), AuthorizationException::class);

                    $role = is_string($data['role'] ?? null) ? $data['role'] : null;
                    $site = is_int($data['site'] ?? null) || is_string($data['site'] ?? null) ? $data['site'] : null;

                    $counts = RequirePasswordChangeForAudienceAction::run($role, $site, canMark: static fn (Model $user): bool => UserResource::canEdit($user)
                        && (Gate::getPolicyFor($user::class) === null || Gate::allows('update', $user)));

                    if ($counts['marked'] === 0) {
                        Notification::make()
                            ->title(__('capell-password-policy::settings.require_change_for_audience_nobody'))
                            ->body($counts['skipped'] === 0
                                ? __('capell-password-policy::settings.require_change_for_audience_nobody_found')
                                : __('capell-password-policy::settings.require_change_for_audience_nobody_editable', ['skipped' => $counts['skipped']]))
                            ->warning()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title(__('capell-password-policy::settings.require_change_for_audience_done', $counts))
                        ->success()
                        ->send();
                }),
        ];
    }

    private function canRequirePasswordChange(): bool
    {
        $schema = resolve(RuntimeSchemaState::class);

        return resolve(PasswordPolicySettingsResolver::class)->settings()->forceChangeEnabled
            && $schema->hasColumn('users', 'must_change_password');
    }
}
