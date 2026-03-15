<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('received_invoice_lines', function (Blueprint $table) {
            $table->id();

            $table->foreignId('received_invoice_id')
                ->constrained('received_invoices')
                ->cascadeOnDelete();

            // Stable key derived from XML line payload (per invoice)
            $table->string('source_hash', 40);

            $table->unsignedInteger('line_no')->nullable();
            $table->text('descrizione')->nullable();

            $table->decimal('quantita', 15, 3)->nullable();
            $table->string('unita_misura', 10)->nullable();
            $table->decimal('prezzo_unitario', 15, 8)->nullable();

            // In FatturaPA DettaglioLinee/PrezzoTotale is usually NET of VAT (imponibile)
            $table->decimal('imponibile', 15, 2)->default(0);
            $table->decimal('aliquota_iva', 5, 2)->nullable();
            $table->string('natura_iva', 8)->nullable();

            // Optional product/article info
            $table->string('product_code_type')->nullable();
            $table->string('product_code')->nullable();

            // Hybrid classification (auto/manual)
            $table->foreignId('product_id')->nullable()
                ->constrained('products')->nullOnDelete();

            $table->foreignId('conto_id')->nullable()
                ->constrained('conti')->nullOnDelete();

            $table->string('accounting_mode')->default('auto'); // auto|manual

            $table->boolean('inventory_enabled')->default(false);
            $table->string('inventory_mode')->default('auto'); // auto|manual
            $table->decimal('inventory_qty', 15, 3)->nullable();

            $table->json('meta')->nullable();

            $table->timestamps();

            $table->unique(['received_invoice_id', 'source_hash'], 'uniq_received_invoice_line_source');
            $table->index(['received_invoice_id']);
            $table->index(['product_id']);
            $table->index(['conto_id']);
            $table->index(['inventory_enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('received_invoice_lines');
    }
};
