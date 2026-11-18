<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('password_policy.maximum_password_length')) {
            $this->migrator->add('password_policy.maximum_password_length', 128);
        }

        // Existing installs keep today's behaviour; the NIST preset and new installs switch it on.
        if (! $this->migrator->exists('password_policy.block_context_words')) {
            $this->migrator->add('password_policy.block_context_words', false);
        }
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('password_policy.maximum_password_length');
        $this->migrator->deleteIfExists('password_policy.block_context_words');
    }
};
