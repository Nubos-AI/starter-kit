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
            'retention_legal_holds',
            function (Blueprint $table): void {
                $table->ulid('id')->primary();
                $table->foreignUlid('tenant_id')->index()->constrained()->cascadeOnDelete();
                $table->foreignUlid('placed_by')->nullable()->index()->constrained('users')->nullOnDelete();
                $table->string('category', 80)->nullable();
                $table->string('subject_type', 120);
                $table->string('subject_id', 64);
                $table->string('reason');
                $table->timestamp('released_at')->nullable();
                $table->softDeletes();
                $table->timestamps();

                $table->index(['tenant_id', 'subject_type', 'subject_id'], 'idx_retention_legal_holds_tenant_id_subject');
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_legal_holds');
    }
};
