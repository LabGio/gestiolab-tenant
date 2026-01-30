<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_serials', function (Blueprint $table) {
            $table->foreignId('invoice_item_id')
                ->nullable()
                ->after('invoice_id')
                ->constrained('invoice_items')
                ->nullOnDelete();

            $table->foreignId('received_invoice_id')
                ->nullable()
                ->after('invoice_item_id')
                ->constrained('received_invoices')
                ->nullOnDelete();

            $table->index(['invoice_item_id'], 'idx_serial_invoice_item');
            $table->index(['received_invoice_id'], 'idx_serial_received_invoice');
        });
    }

    public function down(): void
    {
        Schema::table('product_serials', function (Blueprint $table) {
            $table->dropIndex('idx_serial_invoice_item');
            $table->dropIndex('idx_serial_received_invoice');

            $table->dropConstrainedForeignId('invoice_item_id');
            $table->dropConstrainedForeignId('received_invoice_id');
        });
    }
};
