<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Actions;

use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\Core\Support\TableName;
use Capell\PasswordPolicy\Support\PasswordPolicySettingsResolver;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static int run(?int $keepCount = null, ?int $userId = null, bool $dryRun = false)
 */
final class PrunePasswordHistoryAction
{
    use AsFake;
    use AsObject;

    public function handle(?int $keepCount = null, ?int $userId = null, bool $dryRun = false): int
    {
        if (! resolve(RuntimeSchemaState::class)->hasTable(TableName::resolve('password_policy_password_histories'))) {
            return 0;
        }

        $keepCount ??= resolve(PasswordPolicySettingsResolver::class)->settings()->passwordHistoryCount;
        $keepCount = max(1, $keepCount);
        $deleted = 0;

        DB::table(TableName::resolve('password_policy_password_histories'))
            ->select('user_id')
            ->when($userId !== null, static fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->distinct()
            ->orderBy('user_id')
            ->pluck('user_id')
            ->each(function (mixed $historyUserId) use ($keepCount, $dryRun, &$deleted): void {
                if (! is_numeric($historyUserId)) {
                    return;
                }

                $idsToKeep = DB::table(TableName::resolve('password_policy_password_histories'))
                    ->where('user_id', (int) $historyUserId)->latest()
                    ->orderByDesc('id')
                    ->limit($keepCount)
                    ->pluck('id')
                    ->all();

                $idsToPrune = DB::table(TableName::resolve('password_policy_password_histories'))
                    ->where('user_id', (int) $historyUserId)->latest()
                    ->orderByDesc('id')
                    ->when($idsToKeep !== [], static fn (Builder $query): Builder => $query->whereNotIn('id', $idsToKeep))
                    ->pluck('id');

                $deleted += $idsToPrune->count();

                if ($dryRun || $idsToPrune->isEmpty()) {
                    return;
                }

                DB::table(TableName::resolve('password_policy_password_histories'))
                    ->whereIn('id', $idsToPrune->all())
                    ->delete();
            });

        return $deleted;
    }
}
