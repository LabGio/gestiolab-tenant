<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('id')
                ->constrained('tenants')->restrictOnDelete();
            $table->index(['tenant_id', 'is_active'], 'company_settings_tenant_active_index');
        });

        Schema::table('company_addresses', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('id')
                ->constrained('tenants')->restrictOnDelete();
            $table->index(['tenant_id', 'company_setting_id'], 'company_addresses_tenant_company_index');
        });
    }

    public function down(): void
    {
        Schema::table('company_addresses', function (Blueprint $table) {
            $table->dropIndex('company_addresses_tenant_company_index');
            $table->dropConstrainedForeignId('tenant_id');
        });

        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropIndex('company_settings_tenant_active_index');
            $table->dropConstrainedForeignId('tenant_id');
        });
    }
};
