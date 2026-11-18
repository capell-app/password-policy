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
 * Discloses that password history is kept and when each entry was recorded. The stored hashes
 * are never exported: they are credentials, and an export file that leaves the system must not
 * carry anything that helps guess a password.
 *
 * @method static array<string, mixed> run(Model $subject)
 */
class BuildPasswordHistoryPrivacyExportAction
{
    use AsFake;
    use AsObject;

    /**
     * @return array<string, mixed>
     */
    public function handle(Model $subject): array
    {
        $userModel = config('auth.providers.users.model');

        if (! is_string($userModel) || ! $subject instanceof $userModel || ! $subject->exists || $subject->getKey() === null) {
            return [];
        }

        $table = TableName::resolve('password_policy_password_histories');

        if (! resolve(RuntimeSchemaState::class)->hasTable($table)) {
            return [];
        }

        $recordedAt = DB::table($table)->where('user_id', $subject->getKey())->orderBy('id')->pluck('created_at')->all();

        if ($recordedAt === []) {
            return [];
        }

        return [
            'previous_passwords_kept' => count($recordedAt),
            'recorded_at' => array_map(static fn (mixed $at): ?string => is_string($at) ? $at : null, $recordedAt),
        ];
    }
}
