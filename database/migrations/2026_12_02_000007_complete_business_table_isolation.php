<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'customer_subscriptions', 'subscriptions', 'ddt_freight_types',
            'ddt_goods_appearances', 'ddt_item_serials', 'ddt_reasons',
            'ddt_transportation_methods', 'inbound_ddt_items', 'inbound_ddts',
            'payment_methods', 'processing_types', 'third_party_price_lists',
            'work_order_worker', 'audit_logs',
        ];

        foreach ($tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->foreignId('tenant_id')->nullable()->after('id')
                    ->constrained('tenants')->restrictOnDelete();
                $table->index(['tenant_id'], $tableName . '_tenant_index');
            });
        }

        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropUnique('payment_methods_name_unique');
            $table->dropUnique('payment_methods_code_unique');
            $table->unique(['tenant_id', 'name'], 'payment_methods_tenant_name_unique');
            $table->unique(['tenant_id', 'code'], 'payment_methods_tenant_code_unique');
        });

        Schema::table('processing_types', function (Blueprint $table) {
            $table->dropUnique('processing_types_name_unique');
            $table->dropUnique('processing_types_code_unique');
            $table->unique(['tenant_id', 'name'], 'processing_types_tenant_name_unique');
            $table->unique(['tenant_id', 'code'], 'processing_types_tenant_code_unique');
        });

        Schema::table('inbound_ddts', function (Blueprint $table) {
            $table->dropUnique('inbound_ddts_document_number_unique');
            $table->unique(['tenant_id', 'document_number'], 'inbound_ddts_tenant_document_unique');
        });

        foreach ([
            'ddt_freight_types' => 'ddt_freight_types_name_unique',
            'ddt_goods_appearances' => 'ddt_goods_appearances_name_unique',
            'ddt_reasons' => 'ddt_reasons_name_unique',
            'ddt_transportation_methods' => 'ddt_transportation_methods_name_unique',
        ] as $tableName => $oldUnique) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $oldUnique) {
                $table->dropUnique($oldUnique);
                $table->unique(['tenant_id', 'name'], $tableName . '_tenant_name_unique');
            });
        }

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index(['tenant_id', 'name'], 'subscriptions_tenant_name_index');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex('subscriptions_tenant_name_index');
        });

        foreach ([
            'ddt_freight_types', 'ddt_goods_appearances', 'ddt_reasons', 'ddt_transportation_methods',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropUnique($tableName . '_tenant_name_unique');
                $table->string('name')->unique();
            });
        }

        Schema::table('inbound_ddts', function (Blueprint $table) {
            $table->dropUnique('inbound_ddts_tenant_document_unique');
            $table->string('document_number')->unique();
        });

        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropUnique('payment_methods_tenant_name_unique');
            $table->dropUnique('payment_methods_tenant_code_unique');
            $table->string('name')->unique();
            $table->string('code')->unique();
        });

        Schema::table('processing_types', function (Blueprint $table) {
            $table->dropUnique('processing_types_tenant_name_unique');
            $table->dropUnique('processing_types_tenant_code_unique');
            $table->string('name')->unique();
            $table->string('code', 50)->nullable()->unique();
        });

        foreach ([
            'customer_subscriptions', 'subscriptions', 'ddt_freight_types',
            'ddt_goods_appearances', 'ddt_item_serials', 'ddt_reasons',
            'ddt_transportation_methods', 'inbound_ddt_items', 'inbound_ddts',
            'payment_methods', 'processing_types', 'third_party_price_lists',
            'work_order_worker', 'audit_logs',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropIndex($tableName . '_tenant_index');
                $table->dropConstrainedForeignId('tenant_id');
            });
        }
    }
};
