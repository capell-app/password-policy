<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Actions;

use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\Core\Support\TableName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Removes the stored password hashes kept for reuse checks when a person asks to be erased.
 */
class ErasePasswordHistoryAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $user): int
    {
        $table = TableName::resolve('password_policy_password_histories');

        // Privacy requests carry any subject model; history rows belong to authentication users only, so a
        // subscriber or customer sharing a numeric key with a user must never reach that user's rows.
        $userModel = config('auth.providers.users.model');

        if (! is_string($userModel) || ! $user instanceof $userModel) {
            return 0;
        }

        if (! $user->exists || $user->getKey() === null || ! resolve(RuntimeSchemaState::class)->hasTable($table)) {
            return 0;
        }

        return DB::table($table)->where('user_id', $user->getKey())->delete();
    }
}
