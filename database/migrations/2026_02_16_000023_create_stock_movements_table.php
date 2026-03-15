<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();

            $table->foreignId('product_id')
                ->constrained('products')
                ->restrictOnDelete();

            $table->foreignId('received_invoice_id')->nullable()
                ->constrained('received_invoices')
                ->nullOnDelete();

            $table->foreignId('received_invoice_line_id')->nullable()
                ->constrained('received_invoice_lines')
                ->nullOnDelete();

            // in|out
            $table->string('direction');

            // Keep 3 decimals to match products.stock
            $table->decimal('quantity', 15, 3);

            $table->string('reason')->nullable();
            $table->json('meta')->nullable();

            $table->timestamps();

            // Prevent double-application for the same line
            $table->unique(['received_invoice_line_id'], 'uniq_stock_movement_line');
            $table->index(['product_id']);
            $table->index(['received_invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
