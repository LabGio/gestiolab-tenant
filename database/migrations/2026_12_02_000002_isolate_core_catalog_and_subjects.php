<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropUnique('subjects_customer_code_unique');
            $table->foreignId('tenant_id')->nullable()->after('id')
                ->constrained('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'customer_code'], 'subjects_tenant_customer_code_unique');
            $table->index(['tenant_id', 'is_customer', 'is_supplier'], 'subjects_tenant_role_index');
        });

        foreach (['addresses', 'contacts'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->foreignId('tenant_id')->nullable()->after('customer_id')
                    ->constrained('tenants')->restrictOnDelete();
                $table->index(['tenant_id', 'customer_id'], $tableName === 'addresses'
                    ? 'addresses_tenant_customer_index'
                    : 'contacts_tenant_customer_index');
            });
        }

        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropUnique('product_categories_name_unique');
            $table->foreignId('tenant_id')->nullable()->after('id')
                ->constrained('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'name'], 'product_categories_tenant_name_unique');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_sku_unique');
            $table->dropUnique('products_barcode_unique');
            $table->foreignId('tenant_id')->nullable()->after('id')
                ->constrained('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'sku'], 'products_tenant_sku_unique');
            $table->unique(['tenant_id', 'barcode'], 'products_tenant_barcode_unique');
            $table->index(['tenant_id', 'name'], 'products_tenant_name_index');
            $table->index(['tenant_id', 'category_id'], 'products_tenant_category_index');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique('products_tenant_sku_unique');
            $table->dropUnique('products_tenant_barcode_unique');
            $table->dropIndex('products_tenant_name_index');
            $table->dropIndex('products_tenant_category_index');
            $table->dropConstrainedForeignId('tenant_id');
            $table->string('sku')->unique()->index('idx_sku');
            $table->string('barcode')->nullable()->unique()->index('idx_barcode');
        });

        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropUnique('product_categories_tenant_name_unique');
            $table->dropConstrainedForeignId('tenant_id');
            $table->string('name')->unique()->index('idx_category_name');
        });

        foreach (['addresses', 'contacts'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropIndex($tableName === 'addresses'
                    ? 'addresses_tenant_customer_index'
                    : 'contacts_tenant_customer_index');
                $table->dropConstrainedForeignId('tenant_id');
            });
        }

        Schema::table('subjects', function (Blueprint $table) {
            $table->dropUnique('subjects_tenant_customer_code_unique');
            $table->dropIndex('subjects_tenant_role_index');
            $table->dropConstrainedForeignId('tenant_id');
            $table->string('customer_code', 20)->nullable()->unique();
        });
    }
};
