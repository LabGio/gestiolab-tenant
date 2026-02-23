<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'is_advance')) {
                $table->boolean('is_advance')->default(false)->after('status');
            }

            if (!Schema::hasColumn('invoices', 'advance_amount')) {
                $table->decimal('advance_amount', 10, 2)->nullable()->after('is_advance');
            }

            if (!Schema::hasColumn('invoices', 'final_invoice_id')) {
                $table->foreignId('final_invoice_id')
                    ->nullable()
                    ->after('advance_amount')
                    ->constrained('invoices')
                    ->nullOnDelete();
                $table->index('final_invoice_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'final_invoice_id')) {
                try {
                    $table->dropForeign(['final_invoice_id']);
                } catch (\Throwable $e) {
                }
                try {
                    $table->dropIndex(['final_invoice_id']);
                } catch (\Throwable $e) {
                }
                $table->dropColumn('final_invoice_id');
            }

            if (Schema::hasColumn('invoices', 'advance_amount')) {
                $table->dropColumn('advance_amount');
            }

            if (Schema::hasColumn('invoices', 'is_advance')) {
                $table->dropColumn('is_advance');
            }
        });
    }
};
