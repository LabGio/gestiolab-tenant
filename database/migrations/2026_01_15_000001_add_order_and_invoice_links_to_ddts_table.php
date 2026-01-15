<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ddts', function (Blueprint $table) {
            $table->foreignId('order_id')
                ->nullable()
                ->after('customer_id')
                ->constrained('orders')
                ->nullOnDelete();

            $table->foreignId('invoice_id')
                ->nullable()
                ->after('order_id')
                ->constrained('invoices')
                ->nullOnDelete();

            $table->index(['order_id']);
            $table->index(['invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::table('ddts', function (Blueprint $table) {
            $table->dropForeign(['order_id']);
            $table->dropForeign(['invoice_id']);
            $table->dropIndex(['order_id']);
            $table->dropIndex(['invoice_id']);
            $table->dropColumn(['order_id', 'invoice_id']);
        });
    }
};
