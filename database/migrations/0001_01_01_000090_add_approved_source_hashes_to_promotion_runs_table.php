<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'promotion_runs',
            function (Blueprint $table): void {
                $table->jsonb('approved_source_hashes')->nullable();
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'promotion_runs',
            function (Blueprint $table): void {
                $table->dropColumn('approved_source_hashes');
            }
        );
    }
};
