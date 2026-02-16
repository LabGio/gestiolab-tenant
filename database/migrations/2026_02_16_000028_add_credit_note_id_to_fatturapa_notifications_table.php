<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fatturapa_notifications', function (Blueprint $table) {
            $table->foreignId('credit_note_id')
                ->nullable()
                ->after('invoice_id')
                ->constrained('credit_notes')
                ->nullOnDelete();

            $table->index('credit_note_id');
        });
    }

    public function down(): void
    {
        Schema::table('fatturapa_notifications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credit_note_id');
        });
    }
};
