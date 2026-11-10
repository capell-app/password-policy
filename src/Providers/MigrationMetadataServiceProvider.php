<?php

declare(strict_types=1);

namespace Capell\PasswordPolicy\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\ServiceProvider;
use Override;

final class MigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {

        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/password-policy', __DIR__ . '/../../database/migrations', [
                '2026_05_10_190863_02_create_password_policy_password_histories_table' => 'password_policy_password_histories',
            ]);
        });
    }
}
