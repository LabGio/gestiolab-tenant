<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('received_invoices') || !Schema::hasColumn('received_invoices', 'customer_id')) {
            return;
        }

        Schema::table('received_invoices', function (Blueprint $table) {
            try {
                $table->dropForeign('received_invoices_customer_id_foreign');
            } catch (\Throwable $e) {
                // no-op
            }

            try {
                // Extra index added in the original migration.
                $table->dropIndex('received_invoices_customer_id_index');
            } catch (\Throwable $e) {
                // no-op
            }

            $table->dropColumn('customer_id');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('received_invoices') || Schema::hasColumn('received_invoices', 'customer_id')) {
            return;
        }

        Schema::table('received_invoices', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable();
            $table->index('customer_id');
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });
    }
};
