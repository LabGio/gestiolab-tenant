<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_items', function (Blueprint $table) {
            $table->string('nameproduct', 100)->nullable()->after('product_id');

        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('nameproduct', 100)->nullable()->after('product_id');

        });
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->string('nameproduct', 100)->nullable()->after('product_id');

        });
        Schema::table('ddt_items', function (Blueprint $table) {
            $table->string('nameproduct', 100)->nullable()->after('product_id');

        });
    }

    public function down(): void
    {
        Schema::table('quote_items', function (Blueprint $table) {
            $table->dropColumn(['nameproduct']);
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['nameproduct']);
        });
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn(['nameproduct']);
        });
        Schema::table('ddt_items', function (Blueprint $table) {
            $table->dropColumn(['nameproduct']);
        });
    }
};
