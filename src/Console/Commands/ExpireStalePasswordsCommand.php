<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Console\Commands;

use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\PasswordPolicy\Actions\MarkUserForPasswordChangeAction;
use Capell\PasswordPolicy\Support\PasswordPolicySettingsResolver;
use Capell\PasswordPolicy\Support\PolicyPeople;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

final class ExpireStalePasswordsCommand extends Command
{
    protected $signature = 'capell:password-policy:expire-stale
        {--days= : Override the configured password-expiry age in days}
        {--dry-run : Report matching users without marking them}';

    protected $description = 'Mark users with stale passwords as requiring a password change.';

    public function handle(): int
    {
        $days = $this->positiveIntegerOption('days')
            ?? resolve(PasswordPolicySettingsResolver::class)->settings()->passwordExpiryDays;

        if ($days < 1 || ! $this->hasRequiredColumns()) {
            $this->components->error((string) __('capell-password-policy::commands.expire_stale_unavailable'));

            return self::FAILURE;
        }

        $cutoff = CarbonImmutable::now()->subDays($days);
        $dryRun = (bool) $this->option('dry-run');
        $matched = 0;

        // An account the application or a command made has no date, so its password would never grow old. It starts
        // today: nobody is asked for a new password at once. An account without a password has nothing to change.
        $undated = PolicyPeople::query()->whereNull('password_changed_at')->whereNotNull('password')->where('password', '!=', '');
        $dated = $dryRun ? $undated->count() : $undated->toBase()->update(['password_changed_at' => CarbonImmutable::now()]);

        PolicyPeople::query()
            ->where('must_change_password', false)
            ->whereNotNull('password_changed_at')
            ->where('password_changed_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function (EloquentCollection $users) use ($dryRun, &$matched): void {
                foreach ($users as $user) {
                    $matched++;

                    if (! $dryRun) {
                        MarkUserForPasswordChangeAction::run($user);
                    }
                }
            });

        $this->components->info((string) __('capell-password-policy::commands.expire_stale_complete', [
            'count' => $matched,
        ]));

        if ($dated > 0) {
            $this->components->info((string) __('capell-password-policy::commands.expire_stale_dated', ['count' => $dated]));
        }

        return self::SUCCESS;
    }

    private function hasRequiredColumns(): bool
    {
        $schema = resolve(RuntimeSchemaState::class);

        return $schema->hasTable('users')
            && $schema->hasColumn('users', 'must_change_password')
            && $schema->hasColumn('users', 'password_changed_at');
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

        return ctype_digit($value) ? (int) $value : 0;
    }
}
