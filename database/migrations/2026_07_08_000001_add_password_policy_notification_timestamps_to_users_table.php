<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'password_expiry_warning_sent_at')) {
                $table->timestamp('password_expiry_warning_sent_at')->nullable()->after('password_changed_at');
            }

            if (! Schema::hasColumn('users', 'password_expired_notified_at')) {
                $table->timestamp('password_expired_notified_at')->nullable()->after('password_expiry_warning_sent_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'password_expired_notified_at')) {
                $table->dropColumn('password_expired_notified_at');
            }

            if (Schema::hasColumn('users', 'password_expiry_warning_sent_at')) {
                $table->dropColumn('password_expiry_warning_sent_at');
            }
        });
    }
};
