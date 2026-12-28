<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Actions;

use Capell\Admin\Support\Embedded\CapellPeople;
use Capell\Core\Enums\Install\InstallMode;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Marks every user who holds a role, belongs to a site, or both, as needing a password change.
 *
 * Site membership is a role assignment scoped to that site (the permission team). Global roles are not tied to a
 * site, so a site-only audience does not include them; name the role as well to reach those users.
 */
class RequirePasswordChangeForAudienceAction
{
    use AsFake;
    use AsObject;

    /**
     * @return class-string<Model>
     */
    public static function userModel(): string
    {
        $configured = config('auth.providers.users.model');

        if (is_string($configured) && is_subclass_of($configured, Model::class)) {
            return $configured;
        }

        throw new RuntimeException('Password Policy requires a configured Eloquent users provider model.');
    }

    /**
     * Site membership is a role assignment on the site's permission team, so it needs Spatie teams switched on. In an
     * application's own panel Capell keeps its roles, with their site, itself.
     */
    public static function sitesAreSupported(): bool
    {
        return InstallMode::isEmbedded() || config('permission.teams') === true;
    }

    /**
     * @param  (Closure(Model): bool)|null  $canMark  Users it rejects are skipped and counted separately.
     * @return array{marked: int, skipped: int}
     */
    public function handle(?string $role, int|string|null $siteId, bool $dryRun = false, ?Closure $canMark = null): array
    {
        throw_if(($role === null || $role === '') && ($siteId === null || $siteId === ''), InvalidArgumentException::class, 'Name a role, a site or both.');

        $counts = ['marked' => 0, 'skipped' => 0];

        $this->query($role, $siteId)->chunkById(100, function (EloquentCollection $users) use ($dryRun, $canMark, &$counts): void {
            foreach ($users as $user) {
                if ($canMark instanceof Closure && ! $canMark($user)) {
                    $counts['skipped']++;

                    continue;
                }

                $counts['marked']++;

                if (! $dryRun) {
                    MarkUserForPasswordChangeAction::run($user);
                }
            }
        });

        return $counts;
    }

    /**
     * @return Builder<Model>
     */
    public function query(?string $role, int|string|null $siteId): Builder
    {
        $userModel = self::userModel();

        if (InstallMode::isEmbedded()) {
            return CapellPeople::query(
                $role !== null && $role !== '' ? [$role] : null,
                $siteId !== null && $siteId !== '' ? (int) $siteId : null,
            ) ?? $userModel::query()->whereRaw('1 = 0');
        }

        $user = new $userModel;
        $roleModel = resolve(PermissionRegistrar::class)->getRoleClass();
        $roleInstance = new $roleModel;
        throw_unless($roleInstance instanceof Model, RuntimeException::class, 'Password Policy requires an Eloquent permission role model.');
        $roleTable = $roleInstance->getTable();
        $assignmentTable = self::configString('permission.table_names.model_has_roles', 'model_has_roles');
        $modelKey = self::configString('permission.column_names.model_morph_key', 'model_id');
        $teamKey = self::configString('permission.column_names.team_foreign_key', 'team_id');
        $rolePivotKey = self::configString('permission.column_names.role_pivot_key', 'role_id');
        $roleKey = $roleInstance->getQualifiedKeyName();

        throw_if(($siteId !== null && $siteId !== '') && ! self::sitesAreSupported(), InvalidArgumentException::class, 'Site audiences need Spatie permission teams.');

        return $userModel::query()
            ->whereIn($user->getQualifiedKeyName(), function (QueryBuilder $query) use ($assignmentTable, $roleTable, $roleKey, $rolePivotKey, $modelKey, $teamKey, $user, $role, $siteId): void {
                $query->select($assignmentTable . '.' . $modelKey)
                    ->from($assignmentTable)
                    ->where($assignmentTable . '.model_type', $user->getMorphClass())
                    ->when($siteId !== null && $siteId !== '', static fn (QueryBuilder $query): QueryBuilder => $query->where($assignmentTable . '.' . $teamKey, $siteId))
                    ->when($role !== null && $role !== '', static fn (QueryBuilder $query): QueryBuilder => $query
                        ->join($roleTable, $roleKey, '=', $assignmentTable . '.' . $rolePivotKey)
                        ->where($roleTable . '.name', $role));
            })
            ->orderBy($user->getKeyName());
    }

    private static function configString(string $key, string $default): string
    {
        $value = config($key);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
