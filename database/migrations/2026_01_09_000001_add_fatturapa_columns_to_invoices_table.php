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
        Schema::table('invoices', function (Blueprint $table) {
            // Campi per la gestione FatturaPA
            $table->string('fatturapa_key')->nullable()->comment('Chiave univoca della fattura presso FatturaPA');
            $table->string('fatturapa_status')->nullable()->default('draft')->comment('Stato della fattura: draft, sent, accepted, rejected, notified');
            $table->string('fatturapa_id')->nullable()->comment('ID della fattura presso FatturaPA');
            $table->string('fatturapa_progressive')->nullable()->comment('Progressivo di invio FatturaPA');

            // Tracciamento invio
            $table->timestamp('fatturapa_sent_at')->nullable()->comment('Data/ora di invio a FatturaPA');
            $table->timestamp('fatturapa_accepted_at')->nullable()->comment('Data/ora di accettazione da parte dell\'SDI');
            $table->timestamp('fatturapa_notified_at')->nullable()->comment('Data/ora della notifica di consegna');

            // Gestione errori
            $table->text('fatturapa_error_message')->nullable()->comment('Messaggio di errore se presente');
            $table->json('fatturapa_error_details')->nullable()->comment('Dettagli errore in JSON');

            // File
            $table->string('fatturapa_xml_path')->nullable()->comment('Percorso del file XML generato');
            $table->string('fatturapa_receipt_path')->nullable()->comment('Percorso della ricevuta di trasmissione');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'fatturapa_key',
                'fatturapa_status',
                'fatturapa_id',
                'fatturapa_progressive',
                'fatturapa_sent_at',
                'fatturapa_accepted_at',
                'fatturapa_notified_at',
                'fatturapa_error_message',
                'fatturapa_error_details',
                'fatturapa_xml_path',
                'fatturapa_receipt_path',
            ]);
        });
    }
};
