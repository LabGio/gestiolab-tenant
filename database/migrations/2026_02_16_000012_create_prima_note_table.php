<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prima_note', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_setting_id')->nullable()
                ->constrained('company_settings')->nullOnDelete();

            // Collegamento al documento: fattura passiva importata (ReceivedInvoice)
            $table->foreignId('received_invoice_id')->nullable()
                ->constrained('received_invoices')->nullOnDelete();

            $table->date('data_registrazione');

            // Tipi minimi: ricezione_fattura_passiva, pagamento_fornitore, manuale
            $table->string('tipo');

            // draft/posted/void (minimo ma estendibile)
            $table->string('stato')->default('posted');

            $table->string('descrizione')->nullable();

            // Importi di riepilogo (sempre utili, anche in semplificata)
            $table->decimal('imponibile', 15, 2)->default(0);
            $table->decimal('iva', 15, 2)->default(0);
            $table->decimal('totale', 15, 2)->default(0);

            // Dati controparte (per query/report senza join complessi)
            $table->string('controparte_nome')->nullable();
            $table->string('controparte_piva')->nullable();

            // Spazio per dettagli aggiuntivi (es. aliquote, split payment, ritenute)
            $table->json('meta')->nullable();

            $table->timestamps();

            $table->index(['company_setting_id', 'data_registrazione']);
            $table->index(['tipo', 'stato']);
            $table->index('received_invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prima_note');
    }
};
