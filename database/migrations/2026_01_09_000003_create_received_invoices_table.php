<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('received_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->onDelete('set null');

            // Dati della fattura ricevuta
            $table->string('fatturapa_key')->unique()->comment('Chiave univoca presso FatturaPA');
            $table->string('invoice_number')->comment('Numero della fattura');
            $table->date('invoice_date');

            // Mittente (fornitore)
            $table->string('supplier_vat')->nullable();
            $table->string('supplier_name');
            $table->text('supplier_address')->nullable();

            // Importi
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('total', 15, 2);

            // File
            $table->string('xml_file_path')->comment('Percorso del file XML scaricato');
            $table->string('xml_file_name');

            // Stato
            $table->string('status')->default('received')->comment('received, processed, archived');
            $table->text('notes')->nullable();

            // Metadati
            $table->json('xml_metadata')->nullable()->comment('Metadati estratti dall\'XML');
            $table->string('transmission_date')->nullable();
            $table->string('notification_id')->nullable();

            // Timestamps
            $table->timestamp('received_at')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            // Indici
            $table->index('status');
            $table->index('invoice_date');
            $table->index('supplier_vat');
            $table->index('customer_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('received_invoices');
    }
};
