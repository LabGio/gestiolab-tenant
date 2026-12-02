<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'stock_movements', 'product_serials', 'received_invoices', 'received_invoice_lines',
            'supplier_product_aliases', 'supplier_product_code_aliases', 'supplier_unmatched_products',
            'fatturapa_notifications', 'advance_invoice_relations',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->foreignId('tenant_id')->nullable()->after('id')
                    ->constrained('tenants')->restrictOnDelete();
                $table->index(['tenant_id'], $tableName . '_tenant_index');
            });
        }

        Schema::table('received_invoices', function (Blueprint $table) {
            $table->dropUnique('received_invoices_fatturapa_key_unique');
            $table->unique(['tenant_id', 'fatturapa_key'], 'received_invoices_tenant_fatturapa_key_unique');
        });
    }

    public function down(): void
    {
        Schema::table('received_invoices', function (Blueprint $table) {
            $table->dropUnique('received_invoices_tenant_fatturapa_key_unique');
            $table->string('fatturapa_key')->unique();
        });

        foreach ([
            'stock_movements', 'product_serials', 'received_invoices', 'received_invoice_lines',
            'supplier_product_aliases', 'supplier_product_code_aliases', 'supplier_unmatched_products',
            'fatturapa_notifications', 'advance_invoice_relations',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropIndex($tableName . '_tenant_index');
                $table->dropConstrainedForeignId('tenant_id');
            });
        }
    }
};
