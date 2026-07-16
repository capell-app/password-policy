<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Actions;

use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\PasswordPolicy\Support\PasswordPolicySettingsResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

class RecordPasswordHistoryAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $user, string $passwordHash): void
    {
        $settings = resolve(PasswordPolicySettingsResolver::class)->settings();

        if (! $settings->passwordHistoryEnabled || ! resolve(RuntimeSchemaState::class)->hasTable('password_policy_password_histories')) {
            return;
        }

        DB::table('password_policy_password_histories')->insert([
            'user_id' => $user->getKey(),
            'password' => $passwordHash,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->pruneHistory($user, max(1, $settings->passwordHistoryCount));
    }

    private function pruneHistory(Model $user, int $keepCount): void
    {
        $idsToKeep = DB::table('password_policy_password_histories')
            ->where('user_id', $user->getKey())->latest()
            ->orderByDesc('id')
            ->limit($keepCount)
            ->pluck('id')
            ->all();

        $idsToPrune = DB::table('password_policy_password_histories')
            ->where('user_id', $user->getKey())->latest()
            ->orderByDesc('id')
            ->when($idsToKeep !== [], static fn (Builder $query): Builder => $query->whereNotIn('id', $idsToKeep))
            ->pluck('id');

        if ($idsToPrune->isEmpty()) {
            return;
        }

        DB::table('password_policy_password_histories')
            ->whereIn('id', $idsToPrune->all())
            ->delete();
    }
}
