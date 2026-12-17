<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_preferences', function (Blueprint $table): void {
            $table->dropUnique(['user_id']);
            $table->index('user_id');
            $table->unique(['tenant_id', 'user_id'], 'unq_user_preferences_tenant_user');
        });
    }

    public function down(): void
    {
        Schema::table('user_preferences', function (Blueprint $table): void {
            $table->dropUnique('unq_user_preferences_tenant_user');
            $table->dropIndex(['user_id']);
            $table->unique('user_id');
        });
    }
};
