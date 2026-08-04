<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_product_code_aliases', function (Blueprint $table) {
            $table->id();

            $table->foreignId('supplier_id')
                ->constrained('subjects')
                ->cascadeOnDelete();

            $table->string('code_type')->nullable();
            $table->string('code_value');
            $table->string('normalized_code');

            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();

            $table->decimal('confidence', 5, 2)->nullable();
            $table->string('source', 40)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['supplier_id', 'normalized_code'], 'uq_supplier_code_alias_normalized');
            $table->index(['supplier_id', 'code_type'], 'idx_supplier_code_alias_supplier_type');
            $table->index(['product_id'], 'idx_supplier_code_alias_product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_product_code_aliases');
    }
};
