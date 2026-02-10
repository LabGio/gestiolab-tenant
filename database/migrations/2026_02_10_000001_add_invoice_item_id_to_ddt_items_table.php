<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ddt_items', function (Blueprint $table) {
            $table->foreignId('invoice_item_id')
                ->nullable()
                ->after('order_item_id')
                ->constrained('invoice_items')
                ->nullOnDelete();

            $table->index(['invoice_item_id']);
        });
    }

    public function down(): void
    {
        Schema::table('ddt_items', function (Blueprint $table) {
            $table->dropForeign(['invoice_item_id']);
            $table->dropIndex(['invoice_item_id']);
            $table->dropColumn(['invoice_item_id']);
        });
    }
};
