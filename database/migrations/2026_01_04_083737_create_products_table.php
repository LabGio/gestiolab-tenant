<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Esegue le migrazioni.
     */
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique()->index('idx_category_name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable()->index('idx_parent_id');
            $table->timestamps();
            $table->foreign('parent_id', 'fk_category_parent')
                  ->references('id')->on('product_categories')
                  ->onDelete('set null')
                  ->onUpdate('cascade');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique()->index('idx_sku');
            $table->string('barcode')->unique()->index('idx_barcode');
            $table->string('name')->index('idx_name');
            $table->text('description')->nullable();
            $table->decimal('cost_price', 8, 2);
            $table->decimal('selling_price', 8, 2);
            $table->decimal('vat_rate', 5, 2)->default(22.00);
            $table->decimal('stock', 15, 3)->default(0);
            $table->unsignedBigInteger('category_id')->nullable()->index('idx_category_id');
            $table->boolean('is_active')->default(true)->index('idx_is_active');
            $table->timestamps();
            $table->foreign('category_id', 'fk_products_category')
                  ->references('id')->on('product_categories')
                  ->onDelete('set null')
                  ->onUpdate('cascade');
        });
    }

    /**
     * Annulla le migrazioni.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
