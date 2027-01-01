<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Filament\Settings;

use Capell\Admin\Filament\Contracts\HasSchema;
use Capell\PasswordPolicy\Data\ResolvedPasswordPolicySettingsData;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Override;

class PasswordPolicySettingsSchema implements HasSchema
{
    /**
     * @return array<int, Component>
     */
    #[Override]
    public static function make(Schema $schema): array
    {
        return [
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    Toggle::make('password_expiry_enabled')
                        ->label(__('capell-password-policy::settings.password_expiry_enabled'))
                        ->helperText(__('capell-password-policy::settings.password_expiry_enabled_helper')),
                    TextInput::make('password_expiry_days')
                        ->label(__('capell-password-policy::settings.password_expiry_days'))
                        ->helperText(__('capell-password-policy::settings.password_expiry_days_helper'))
                        ->integer()
                        ->minValue(1)
                        ->required()
                        ->visible(fn (callable $get): bool => (bool) $get('password_expiry_enabled')),
                    Toggle::make('password_expiry_warning_notifications_enabled')
                        ->label(__('capell-password-policy::settings.password_expiry_warning_notifications_enabled'))
                        ->visible(fn (callable $get): bool => (bool) $get('password_expiry_enabled')),
                    TextInput::make('password_expiry_warning_days')
                        ->label(__('capell-password-policy::settings.password_expiry_warning_days'))
                        ->helperText(__('capell-password-policy::settings.password_expiry_warning_days_helper'))
                        ->integer()
                        ->minValue(1)
                        ->required()
                        ->visible(fn (callable $get): bool => (bool) $get('password_expiry_enabled') && (bool) $get('password_expiry_warning_notifications_enabled')),
                ]),
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    Toggle::make('force_change_enabled')
                        ->label(__('capell-password-policy::settings.force_change_enabled'))
                        ->helperText(__('capell-password-policy::settings.force_change_enabled_helper')),
                ]),
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('minimum_password_length')
                        ->label(__('capell-password-policy::settings.minimum_password_length'))
                        ->helperText(__('capell-password-policy::settings.minimum_password_length_helper'))
                        ->integer()
                        ->minValue(8)
                        ->required(),
                    TextInput::make('maximum_password_length')
                        ->label(__('capell-password-policy::settings.maximum_password_length'))
                        ->helperText(__('capell-password-policy::settings.maximum_password_length_helper'))
                        ->integer()
                        ->minValue(ResolvedPasswordPolicySettingsData::MINIMUM_ALLOWED_MAXIMUM_LENGTH)
                        ->maxValue(1024)
                        ->gte('minimum_password_length')
                        ->required(),
                    Toggle::make('block_context_words')
                        ->label(__('capell-password-policy::settings.block_context_words'))
                        ->helperText(__('capell-password-policy::settings.block_context_words_helper')),
                    Toggle::make('require_mixed_case')
                        ->label(__('capell-password-policy::settings.require_mixed_case'))
                        ->helperText(__('capell-password-policy::settings.require_mixed_case_helper')),
                    Toggle::make('require_numbers')
                        ->label(__('capell-password-policy::settings.require_numbers'))
                        ->helperText(__('capell-password-policy::settings.require_numbers_helper')),
                    Toggle::make('require_symbols')
                        ->label(__('capell-password-policy::settings.require_symbols'))
                        ->helperText(__('capell-password-policy::settings.require_symbols_helper')),
                ]),
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    Toggle::make('compromised_password_checks_enabled')
                        ->label(__('capell-password-policy::settings.compromised_password_checks_enabled'))
                        ->helperText(__('capell-password-policy::settings.compromised_password_checks_enabled_helper')),
                    Toggle::make('password_history_enabled')
                        ->label(__('capell-password-policy::settings.password_history_enabled'))
                        ->helperText(__('capell-password-policy::settings.password_history_enabled_helper')),
                    TextInput::make('password_history_count')
                        ->label(__('capell-password-policy::settings.password_history_count'))
                        ->helperText(__('capell-password-policy::settings.password_history_count_helper'))
                        ->integer()
                        ->minValue(1)
                        ->required()
                        ->visible(fn (callable $get): bool => (bool) $get('password_history_enabled')),
                ]),
        ];
    }
}
