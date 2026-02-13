<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fatturapa_notifications', function (Blueprint $table) {
            $table->foreignId('received_invoice_id')
                ->nullable()
                ->after('invoice_id')
                ->constrained('received_invoices')
                ->onDelete('cascade');

            $table->index('received_invoice_id');
        });
    }

    public function down(): void
    {
        Schema::table('fatturapa_notifications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('received_invoice_id');
        });
    }
};
