<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Console\Commands;

use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\PasswordPolicy\Actions\MarkUserForPasswordChangeAction;
use Capell\PasswordPolicy\Actions\RequirePasswordChangeForAudienceAction;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

final class RequirePasswordChangeCommand extends Command
{
    protected $signature = 'capell:password-policy:require-change
        {--user-id= : Mark one user by ID}
        {--all : Mark every user}
        {--role= : Mark every user who holds this role}
        {--site= : Mark every user with a role on this site ID}
        {--dry-run : Report matching users without marking them}';

    protected $description = 'Mark users as requiring a password change.';

    public function handle(): int
    {
        $userId = $this->positiveIntegerOption('user-id');
        $all = (bool) $this->option('all');
        $role = $this->stringOption('role');
        $siteId = $this->positiveIntegerOption('site');
        $audience = $role !== null || $siteId !== null;
        $scopes = count(array_filter([$userId !== null, $all, $audience]));

        if ($userId === 0 || $siteId === 0 || $scopes !== 1) {
            $this->components->error((string) __('capell-password-policy::commands.require_change_scope_required'));

            return self::FAILURE;
        }

        if ($siteId !== null && ! RequirePasswordChangeForAudienceAction::sitesAreSupported()) {
            $this->components->error((string) __('capell-password-policy::commands.require_change_sites_unsupported'));

            return self::FAILURE;
        }

        if (! resolve(RuntimeSchemaState::class)->hasColumn('users', 'must_change_password')) {
            $this->components->error((string) __('capell-password-policy::commands.require_change_unavailable'));

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        if ($audience) {
            $marked = RequirePasswordChangeForAudienceAction::run($role, $siteId, $dryRun)['marked'];
        } else {
            $marked = 0;
            RequirePasswordChangeForAudienceAction::userModel()::query()
                ->when($userId !== null, static fn (Builder $query): Builder => $query->whereKey($userId))
                ->orderBy('id')
                ->chunkById(100, function (EloquentCollection $users) use ($dryRun, &$marked): void {
                    foreach ($users as $user) {
                        $marked++;

                        if (! $dryRun) {
                            MarkUserForPasswordChangeAction::run($user);
                        }
                    }
                });
        }

        $this->components->info((string) __('capell-password-policy::commands.require_change_complete', [
            'count' => $marked,
        ]));

        return self::SUCCESS;
    }

    private function stringOption(string $name): ?string
    {
        $option = $this->option($name);

        return is_string($option) && trim($option) !== '' ? trim($option) : null;
    }

    private function positiveIntegerOption(string $name): ?int
    {
        $option = $this->option($name);

        if ($option === null || $option === '') {
            return null;
        }

        if (! is_string($option) && ! is_int($option)) {
            return 0;
        }

        $value = (string) $option;

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : 0;
    }
}
