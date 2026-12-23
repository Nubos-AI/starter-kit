<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'retention_runs',
            function (Blueprint $table): void {
                $table->ulid('id')->primary();
                $table->foreignUlid('tenant_id')->index()->constrained()->cascadeOnDelete();
                $table->string('category', 80);
                $table->boolean('is_dry_run');
                $table->string('mode', 20);
                $table->unsignedInteger('matched_count');
                $table->unsignedInteger('held_count');
                $table->unsignedInteger('processed_count');
                $table->unsignedInteger('failed_count');
                $table->timestamp('cutoff_at');
                $table->timestamp('started_at');
                $table->timestamp('finished_at');
                $table->timestamps();

                $table->index(['tenant_id', 'category', 'started_at'], 'idx_retention_runs_tenant_id_category_started_at');
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_runs');
    }
};
