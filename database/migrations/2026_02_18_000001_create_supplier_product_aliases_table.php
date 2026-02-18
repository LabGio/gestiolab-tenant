<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_product_aliases', function (Blueprint $table) {
            $table->id();

            $table->foreignId('supplier_id')
                ->constrained('suppliers')
                ->cascadeOnDelete();

            $table->string('alias_description');

            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();

            $table->decimal('confidence', 5, 2)->nullable();
            $table->timestamp('last_used_at')->nullable();

            $table->timestamps();

            $table->unique(['supplier_id', 'alias_description'], 'uq_supplier_alias_description');
            $table->index(['supplier_id'], 'idx_supplier_product_aliases_supplier_id');
            $table->index(['product_id'], 'idx_supplier_product_aliases_product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_product_aliases');
    }
};
