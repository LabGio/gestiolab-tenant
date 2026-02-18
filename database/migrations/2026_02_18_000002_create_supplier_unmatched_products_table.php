<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_unmatched_products', function (Blueprint $table) {
            $table->id();

            $table->foreignId('supplier_id')
                ->constrained('suppliers')
                ->cascadeOnDelete();

            $table->string('description');
            $table->unsignedInteger('occurrences')->default(1);

            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();

            $table->json('sample_context')->nullable();

            $table->timestamps();

            $table->unique(['supplier_id', 'description'], 'uq_supplier_unmatched_description');
            $table->index(['supplier_id'], 'idx_supplier_unmatched_supplier_id');
            $table->index(['occurrences'], 'idx_supplier_unmatched_occurrences');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_unmatched_products');
    }
};
