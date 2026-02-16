<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_notes', function (Blueprint $table) {
            if (!Schema::hasColumn('credit_notes', 'invoice_id')) {
                $table->foreignId('invoice_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('invoices')
                    ->nullOnDelete();

                $table->index(['invoice_id']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('credit_notes', function (Blueprint $table) {
            if (Schema::hasColumn('credit_notes', 'invoice_id')) {
                // Drop FK first (Laravel default name: credit_notes_invoice_id_foreign)
                try {
                    $table->dropForeign(['invoice_id']);
                } catch (Throwable $e) {
                    // ignore if foreign key name differs or already dropped
                }

                try {
                    $table->dropIndex(['invoice_id']);
                } catch (Throwable $e) {
                    // ignore if index name differs or already dropped
                }

                $table->dropColumn('invoice_id');
            }
        });
    }
};
