<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_serials', function (Blueprint $table) {
            $table->dropUnique('product_serials_serial_number_unique');
            $table->unique(['tenant_id', 'serial_number'], 'product_serials_tenant_serial_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('product_serials')->select('serial_number')->groupBy('serial_number')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Impossibile ripristinare unicità globale: numeri seriali duplicati tra tenant.');
        }

        Schema::table('product_serials', function (Blueprint $table) {
            $table->dropUnique('product_serials_tenant_serial_unique');
            $table->unique('serial_number', 'product_serials_serial_number_unique');
        });
    }
};
