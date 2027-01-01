<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Filament\Extenders;

use Capell\Admin\Data\Schemas\UserSchemaContextData;
use Capell\Admin\Filament\Resources\Users\UserResource;
use Capell\Admin\Support\Bridges\AbstractUserResourceBridge;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\PasswordPolicy\Actions\MarkUserForPasswordChangeAction;
use Capell\PasswordPolicy\Actions\NotifyPasswordPolicyLifecycleEventAction;
use Capell\PasswordPolicy\Actions\RecordPasswordHistoryAction;
use Capell\PasswordPolicy\Actions\RevokeOtherSessionsAction;
use Capell\PasswordPolicy\Actions\RotateRememberTokenAction;
use Capell\PasswordPolicy\Actions\ValidatePasswordChangeAction;
use Capell\PasswordPolicy\Data\PasswordChangeData;
use Capell\PasswordPolicy\Enums\PasswordPolicyLifecycleEvent;
use Capell\PasswordPolicy\Events\PasswordChanged;
use Capell\PasswordPolicy\Providers\PasswordPolicyServiceProvider;
use Capell\PasswordPolicy\Support\PasswordPolicySettingsResolver;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Override;

final class PasswordPolicyUserResourceBridge extends AbstractUserResourceBridge
{
    /** @var array<string, string> */
    private array $pendingPasswordHistoryHashes = [];

    #[Override]
    public function supports(UserSchemaContextData $context): bool
    {
        return config('capell-password-policy.enabled', true) === true
            && CapellCore::isPackageEnabled(PasswordPolicyServiceProvider::$packageName);
    }

    #[Override]
    public function mutateDataBeforeCreate(array $data): array
    {
        if ($this->hasNoPassword($data)) {
            return $data;
        }

        $settings = resolve(PasswordPolicySettingsResolver::class)->settings();

        ValidatePasswordChangeAction::run(
            null,
            $this->passwordChangeData($data),
            $settings->compromisedPasswordChecksEnabled,
        );

        return $data;
    }

    #[Override]
    public function afterCreate(Model $record): void
    {
        $this->persistPasswordPolicyAttributes($record);
    }

    #[Override]
    public function mutateDataBeforeSave(Model $record, array $data): array
    {
        if ($this->hasNoPassword($data)) {
            return $data;
        }

        $settings = resolve(PasswordPolicySettingsResolver::class)->settings();

        ValidatePasswordChangeAction::run(
            $record,
            $this->passwordChangeData($data),
            $settings->compromisedPasswordChecksEnabled,
        );

        $this->pendingPasswordHistoryHashes[$this->recordHistoryKey($record)] = (string) $record->getAttribute('password');

        return $data;
    }

    #[Override]
    public function afterSave(Model $record): void
    {
        if (! $record->wasChanged('password')) {
            return;
        }

        $recordHistoryKey = $this->recordHistoryKey($record);
        $passwordHash = $this->pendingPasswordHistoryHashes[$recordHistoryKey] ?? null;
        unset($this->pendingPasswordHistoryHashes[$recordHistoryKey]);

        if (is_string($passwordHash) && $passwordHash !== '') {
            RecordPasswordHistoryAction::run($record, $passwordHash);
        }

        $this->persistPasswordPolicyAttributes($record);

        // An administrator resetting a compromised account must also end the sessions and cookies already issued.
        RotateRememberTokenAction::run($record);

        if ($record instanceof Authenticatable) {
            RevokeOtherSessionsAction::run($record);
        }

        NotifyPasswordPolicyLifecycleEventAction::run(
            PasswordPolicyLifecycleEvent::PasswordChanged,
            new PasswordChanged($record, 'password-policy.admin-user-form'),
        );
    }

    #[Override]
    public function columns(): array
    {
        if (! $this->hasPasswordPolicyColumns()) {
            return [];
        }

        return [
            IconColumn::make('must_change_password')
                ->label(__('capell-password-policy::users.must_change_password'))
                ->boolean()
                ->toggleable(),
            TextColumn::make('password_changed_at')
                ->label(__('capell-password-policy::users.password_changed_at'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    #[Override]
    public function filters(): array
    {
        if (! $this->hasPasswordPolicyColumns()) {
            return [];
        }

        return [
            TernaryFilter::make('must_change_password')
                ->label(__('capell-password-policy::users.must_change_password')),
            Filter::make('password_policy_expired')
                ->label(__('capell-password-policy::users.password_expired'))
                ->visible(fn (): bool => resolve(PasswordPolicySettingsResolver::class)->settings()->passwordExpiryEnabled)
                ->query(fn (Builder $query): Builder => $this->expiredPasswordQuery($query)),
            Filter::make('password_policy_missing_password_changed_at')
                ->label(__('capell-password-policy::users.password_never_changed'))
                ->query(fn (Builder $query): Builder => $query->whereNull('password_changed_at')),
        ];
    }

    #[Override]
    public function recordActions(): array
    {
        if (! $this->canRequirePasswordChange()) {
            return [];
        }

        return [
            Action::make('require_password_change')
                ->label(__('capell-password-policy::users.require_password_change'))
                ->icon(Heroicon::OutlinedKey)
                ->visible(fn (Model $record): bool => $this->canMarkUser($record))
                ->action(fn (Model $record): null => $this->markUser($record)),
        ];
    }

    #[Override]
    public function toolbarActions(): array
    {
        if (! $this->canRequirePasswordChange()) {
            return [];
        }

        return [
            BulkAction::make('require_password_change')
                ->label(__('capell-password-policy::users.require_password_change'))
                ->icon(Heroicon::OutlinedKey)
                ->action(function (Collection $records): void {
                    $records = $records->whereInstanceOf(Model::class);
                    $marked = $records->filter(fn (Model $record): bool => $this->canMarkUser($record));
                    $kept = $records->diffKeys($marked);
                    $marked->each(fn (Model $record): null => $this->markUser($record));

                    $notification = Notification::make()
                        ->title(trans_choice('capell-password-policy::users.password_change_required', $marked->count()));

                    if ($kept->isEmpty()) {
                        $notification->success()->send();

                        return;
                    }

                    $notification->warning()
                        ->body(__('capell-password-policy::users.password_change_not_required', [
                            'people' => $kept->map(fn (Model $record): string => $this->nameOf($record))->implode(', '),
                        ]))
                        ->send();
                }),
        ];
    }

    private function nameOf(Model $record): string
    {
        $name = $record->getAttribute('name') ?? $record->getAttribute('email');

        return e(is_string($name) && $name !== '' ? $name : '#' . $this->recordHistoryKey($record));
    }

    /** @param array<string, mixed> $data */
    private function hasNoPassword(array $data): bool
    {
        return ! array_key_exists('password', $data) || blank($data['password']);
    }

    /** @param array<string, mixed> $data */
    private function passwordChangeData(array $data): PasswordChangeData
    {
        $password = (string) $data['password'];

        return new PasswordChangeData(
            password: $password,
            passwordConfirmation: $password,
            requireCurrentPassword: false,
        );
    }

    private function persistPasswordPolicyAttributes(Model $record): void
    {
        $values = [];
        $schema = resolve(RuntimeSchemaState::class);

        if ($schema->hasColumn($record->getTable(), 'password_changed_at')) {
            $values['password_changed_at'] = now();
        }

        if ($schema->hasColumn($record->getTable(), 'must_change_password')) {
            $values['must_change_password'] = false;
        }

        if ($values === []) {
            return;
        }

        $record->forceFill($values)->save();
    }

    private function recordHistoryKey(Model $record): string
    {
        return $record->getTable() . ':' . $record->getKey();
    }

    private function hasPasswordPolicyColumns(): bool
    {
        $schema = resolve(RuntimeSchemaState::class);

        return $schema->hasTable('users')
            && $schema->hasColumn('users', 'must_change_password')
            && $schema->hasColumn('users', 'password_changed_at');
    }

    private function canRequirePasswordChange(): bool
    {
        $settings = resolve(PasswordPolicySettingsResolver::class)->settings();

        return $this->hasPasswordPolicyColumns() && $settings->forceChangeEnabled;
    }

    private function canMarkUser(Model $record): bool
    {
        if (! $this->canRequirePasswordChange() || ! UserResource::canEdit($record)) {
            return false;
        }

        if (Gate::getPolicyFor($record::class) === null) {
            return true;
        }

        return Gate::allows('update', $record);
    }

    private function markUser(Model $record): null
    {
        throw_unless($this->canMarkUser($record), AuthorizationException::class);

        MarkUserForPasswordChangeAction::run($record);

        return null;
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function expiredPasswordQuery(Builder $query): Builder
    {
        $settings = resolve(PasswordPolicySettingsResolver::class)->settings();

        return $query->where(function (Builder $passwordQuery) use ($settings): void {
            $passwordQuery->where('password_changed_at', '<=', now()->subDays(max(1, $settings->passwordExpiryDays)));
        });
    }
}
