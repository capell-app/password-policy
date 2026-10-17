<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Filament\Pages;

use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Capell\Core\Facades\CapellCore;
use Capell\PasswordPolicy\Filament\Settings\PasswordPolicySettingsSchema;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\PasswordPolicy\Settings\PasswordPolicySettings;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Override;
use UnitEnum;

class PasswordPolicySettingsPage extends SettingsPage
{
    use HasPageShield;

    public const string VIEW_PERMISSION = 'View:PasswordPolicySettingsPage';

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
            && auth()->user()?->can(self::VIEW_PERMISSION) === true;
    }

    #[Override]
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('capell-admin::navigation.group_system');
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
}
