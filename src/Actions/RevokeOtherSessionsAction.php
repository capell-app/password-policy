<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Signs a user out everywhere except the browser that changed the password.
 *
 * Only the database session driver can be revoked per user from here; other drivers rely on the host's
 * AuthenticateSession middleware, which compares the stored password hash on every request.
 */
class RevokeOtherSessionsAction
{
    use AsFake;
    use AsObject;

    public function handle(Authenticatable $user): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        $configured = config('session.table');
        $table = is_string($configured) ? $configured : 'sessions';
        $connection = config('session.connection');
        $connection = is_string($connection) ? $connection : null;
        $schema = Schema::connection($connection);

        if (! $schema->hasTable($table) || ! $schema->hasColumn($table, 'user_id')) {
            return 0;
        }

        $query = DB::connection($connection)->table($table)->where('user_id', $user->getAuthIdentifier());

        try {
            $current = session()->getId();
        } catch (Throwable) {
            $current = '';
        }

        if ($current !== '') {
            $query->where('id', '!=', $current);
        }

        return $query->delete();
    }
}
