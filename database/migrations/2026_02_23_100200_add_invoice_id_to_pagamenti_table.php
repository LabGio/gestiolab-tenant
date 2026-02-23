<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagamenti', function (Blueprint $table) {
            if (!Schema::hasColumn('pagamenti', 'invoice_id')) {
                $table->foreignId('invoice_id')
                    ->nullable()
                    ->after('received_invoice_id')
                    ->constrained('invoices')
                    ->nullOnDelete();
                $table->index(['invoice_id']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('pagamenti', function (Blueprint $table) {
            if (Schema::hasColumn('pagamenti', 'invoice_id')) {
                try {
                    $table->dropForeign(['invoice_id']);
                } catch (\Throwable $e) {
                }
                try {
                    $table->dropIndex(['invoice_id']);
                } catch (\Throwable $e) {
                }
                $table->dropColumn('invoice_id');
            }
        });
    }
};
