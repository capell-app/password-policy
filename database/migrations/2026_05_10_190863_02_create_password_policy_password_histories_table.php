<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || TableName::existsAndIsOwned('password_policy_password_histories', basename(__FILE__, '.php'))) {
            return;
        }

        Schema::create(TableName::resolve('password_policy_password_histories'), function (Blueprint $table): void {
            $table->id();
            $table->foreignUserId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('password');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('password_policy_password_histories'));
    }
};
