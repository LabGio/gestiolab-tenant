<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique('orders_order_number_unique');
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'order_number'], 'orders_tenant_number_unique');
            $table->index(['tenant_id', 'customer_id'], 'orders_tenant_customer_index');
        });

        foreach ([
            'quotes' => ['column' => 'quote_number', 'number' => 'quotes_tenant_number_unique'],
            'ddts' => ['column' => 'ddt_number', 'number' => 'ddts_tenant_number_unique'],
            'invoices' => ['column' => 'invoice_number', 'number' => 'invoices_tenant_number_unique'],
            'credit_notes' => ['column' => 'credit_note_number', 'number' => 'credit_notes_tenant_number_unique'],
        ] as $tableName => $config) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $config) {
                $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->restrictOnDelete();
                $table->unique(['tenant_id', $config['column']], $config['number']);
                $table->index(['tenant_id', 'customer_id'], $tableName . '_tenant_customer_index');
            });
        }

        foreach ([
            'order_items' => 'order_id',
            'quote_items' => 'quote_id',
            'ddt_items' => 'ddt_id',
            'invoice_items' => 'invoice_id',
            'credit_note_items' => 'credit_note_id',
        ] as $tableName => $parentColumn) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $parentColumn) {
                $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->restrictOnDelete();
                $table->index(['tenant_id', $parentColumn, 'product_id'], $tableName . '_tenant_parent_product_index');
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'order_items', 'quote_items', 'ddt_items', 'invoice_items', 'credit_note_items',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropIndex($tableName . '_tenant_parent_product_index');
                $table->dropConstrainedForeignId('tenant_id');
            });
        }

        foreach ([
            'quotes' => ['number' => 'quotes_tenant_number_unique'],
            'ddts' => ['number' => 'ddts_tenant_number_unique'],
            'invoices' => ['number' => 'invoices_tenant_number_unique'],
            'credit_notes' => ['number' => 'credit_notes_tenant_number_unique'],
        ] as $tableName => $config) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $config) {
                $table->dropUnique($config['number']);
                $table->dropIndex($tableName . '_tenant_customer_index');
                $table->dropConstrainedForeignId('tenant_id');
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique('orders_tenant_number_unique');
            $table->dropIndex('orders_tenant_customer_index');
            $table->dropConstrainedForeignId('tenant_id');
            $table->unique('order_number');
        });
    }
};
