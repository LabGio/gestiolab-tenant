<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prima_note', function (Blueprint $table) {
            if (!Schema::hasColumn('prima_note', 'invoice_id')) {
                $table->foreignId('invoice_id')
                    ->nullable()
                    ->after('received_invoice_id')
                    ->constrained('invoices')
                    ->cascadeOnDelete();

                $table->index(['invoice_id']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('prima_note', function (Blueprint $table) {
            if (Schema::hasColumn('prima_note', 'invoice_id')) {
                try {
                    $table->dropForeign(['invoice_id']);
                } catch (\Throwable $e) {
                    // noop
                }

                try {
                    $table->dropIndex(['invoice_id']);
                } catch (\Throwable $e) {
                    // noop
                }

                $table->dropColumn('invoice_id');
            }
        });
    }
};
