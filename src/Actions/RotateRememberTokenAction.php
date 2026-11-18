<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Actions;

use Capell\Core\Support\Database\RuntimeSchemaState;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * A remember-me cookie must not outlive the password it was issued under.
 */
class RotateRememberTokenAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $user): void
    {
        if (! $user instanceof Authenticatable || ! resolve(RuntimeSchemaState::class)->hasColumn($user->getTable(), $user->getRememberTokenName())) {
            return;
        }

        $user->forceFill([$user->getRememberTokenName() => Str::random(60)])->saveQuietly();
    }
}
