<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'retention_rules',
            function (Blueprint $table): void {
                $table->ulid('id')->primary();
                $table->foreignUlid('tenant_id')->index()->constrained()->cascadeOnDelete();
                $table->foreignUlid('approved_by')->nullable()->index()->constrained('users')->nullOnDelete();
                $table->string('category', 80);
                $table->boolean('is_enabled')->default(false);
                $table->string('mode', 20);
                $table->unsignedInteger('retain_days')->nullable();
                $table->string('legal_basis')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->softDeletes();
                $table->timestamps();
            }
        );

        DB::statement('CREATE UNIQUE INDEX unq_retention_rules_tenant_id_category ON retention_rules (tenant_id, category) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_rules');
    }
};
