<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('shipping_address_id')->nullable()->after('customer_id');
            $table->index('shipping_address_id');
            $table->foreign('shipping_address_id')
                ->references('address_id')
                ->on('addresses')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['shipping_address_id']);
            $table->dropIndex(['shipping_address_id']);
            $table->dropColumn('shipping_address_id');
        });
    }
};
