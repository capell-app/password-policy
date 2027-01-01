<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Filament\Pages;

use BackedEnum;
use Capell\Admin\Support\AdminPanelEntrypoint;
use Capell\Admin\Support\Embedded\CapellScreen;
use Capell\Core\Enums\Install\InstallMode;
use Capell\Core\Facades\CapellCore;
use Capell\PasswordPolicy\Actions\EvaluatePasswordPolicyAction;
use Capell\PasswordPolicy\Actions\UpdatePasswordAction;
use Capell\PasswordPolicy\Data\PasswordChangeData;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\PasswordPolicy\View\Components\PasswordStrengthMeter;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportRedirects\Redirector;
use Override;

/**
 * @property Schema $form
 */
class ForcedPasswordChangePage extends Page implements HasForms
{
    use InteractsWithForms;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $slug = 'password-policy/change-password';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'capell-password-policy::filament.pages.forced-password-change';

    #[Override]
    public static function canAccess(): bool
    {
        if (config('capell-password-policy.enabled', true) !== true
            || ! CapellCore::isPackageEnabled(PasswordPolicyServiceProvider::$packageName)) {
            return false;
        }

        $user = auth()->user();

        if (! $user instanceof Model) {
            return false;
        }

        // Anyone who uses Capell may change their own password here, also before it runs out.
        return ! InstallMode::isEmbedded() || CapellScreen::isFor($user);
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    #[Override]
    public function getTitle(): string|Htmlable
    {
        return __('capell-password-policy::password_change.title');
    }

    public function getDescription(): string
    {
        $user = auth()->user();
        $required = $user instanceof Model && EvaluatePasswordPolicyAction::run($user)->shouldRedirect();

        return (string) __('capell-password-policy::password_change.' . ($required ? 'description' : 'description_own_choice'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('current_password')
                    ->label(__('capell-password-policy::password_change.current_password'))
                    ->password()
                    ->required()
                    ->autocomplete('current-password'),
                TextInput::make('password')
                    ->label(__('capell-password-policy::password_change.password'))
                    ->password()
                    ->required()
                    ->autocomplete('new-password')
                    ->extraInputAttributes(['data-capell-password-policy-input' => 'new'])
                    ->belowContent(static fn (): Htmlable => new HtmlString(Blade::renderComponent(
                        new PasswordStrengthMeter(input: '[data-capell-password-policy-input=new]'),
                    ))),
                TextInput::make('password_confirmation')
                    ->label(__('capell-password-policy::password_change.password_confirmation'))
                    ->password()
                    ->required()
                    ->autocomplete('new-password')
                    ->same('password'),
            ])
            ->statePath('data');
    }

    public function updatePassword(): RedirectResponse|Redirector
    {
        $user = auth()->user();

        abort_unless($user instanceof Model, 403);

        /** @var array{current_password?: string, password?: string, password_confirmation?: string} $data */
        $data = $this->form->getState();

        UpdatePasswordAction::run(
            $user,
            new PasswordChangeData(
                password: $data['password'] ?? '',
                passwordConfirmation: $data['password_confirmation'] ?? '',
                currentPassword: $data['current_password'] ?? '',
            ),
        );

        // Filament signs out every browser whose session holds an earlier password. This one has just set the new one.
        session()->put('password_hash_' . Filament::getAuthGuard(), $user->getAttribute('password'));

        Notification::make()
            ->success()
            ->title(__('capell-password-policy::password_change.updated'))
            ->send();

        $panelUrl = Filament::getCurrentPanel()?->getUrl() ?? url(AdminPanelEntrypoint::panelPath());

        return Redirect::to($panelUrl);
    }
}
