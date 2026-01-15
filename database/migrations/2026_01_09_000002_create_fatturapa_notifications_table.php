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
        Schema::create('fatturapa_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->onDelete('cascade');

            // Dati della notifica
            $table->string('notification_type')->comment('Tipo: trasmissione, consegna, ricevimento, rifiuto, etc');
            $table->string('fatturapa_notification_id')->nullable()->unique()->comment('ID della notifica presso FatturaPA');
            $table->string('status')->comment('Stato: pending, processed, failed');

            // Dettagli
            $table->json('notification_data')->comment('Dati completi della notifica');
            $table->text('description')->nullable();

            // File
            $table->string('file_name')->nullable()->comment('Nome del file allegato');
            $table->string('file_path')->nullable()->comment('Percorso del file scaricato');

            // Timestamp
            $table->timestamp('received_at')->nullable()->comment('Data/ora della notifica');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            // Indici
            $table->index('invoice_id');
            $table->index('status');
            $table->index('notification_type');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fatturapa_notifications');
    }
};
