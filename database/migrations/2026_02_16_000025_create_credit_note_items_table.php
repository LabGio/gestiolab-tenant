<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('credit_note_id')
                ->constrained('credit_notes')
                ->cascadeOnDelete();

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('nameproduct', 100)->nullable();
            $table->string('description', 1000)->nullable();
            $table->string('sku')->nullable();
            $table->string('barcode')->nullable();

            $table->decimal('quantity', 10, 3);
            $table->decimal('price', 8, 2);
            $table->decimal('vat_rate', 5, 2)->default(22.00);
            $table->decimal('subtotal', 10, 2);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_note_items');
    }
};
