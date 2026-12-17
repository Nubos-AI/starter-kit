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
            'relationship_types',
            function (Blueprint $table): void {
                $table
                    ->foreignUlid('candidate_scope_relationship_type_id')
                    ->nullable()
                    ->index()
                    ->constrained('relationship_types')
                    ->nullOnDelete();
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'relationship_types',
            function (Blueprint $table): void {
                $table->dropConstrainedForeignId('candidate_scope_relationship_type_id');
            }
        );
    }
};
