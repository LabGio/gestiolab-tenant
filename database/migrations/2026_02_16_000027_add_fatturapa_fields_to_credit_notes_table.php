<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_notes', function (Blueprint $table) {
            // FatturaPA (ciclo attivo) - come invoices
            $table->string('fatturapa_key')->nullable()->index();
            $table->string('fatturapa_status')->nullable()->index();
            $table->string('fatturapa_id')->nullable();
            $table->string('fatturapa_progressive')->nullable();

            $table->timestamp('fatturapa_sent_at')->nullable();
            $table->timestamp('fatturapa_accepted_at')->nullable();
            $table->timestamp('fatturapa_notified_at')->nullable();

            $table->text('fatturapa_error_message')->nullable();
            $table->json('fatturapa_error_details')->nullable();

            $table->string('fatturapa_xml_path')->nullable();
            $table->string('fatturapa_receipt_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('credit_notes', function (Blueprint $table) {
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
