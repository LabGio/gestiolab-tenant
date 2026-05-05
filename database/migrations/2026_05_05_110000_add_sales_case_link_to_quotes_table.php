<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->foreignId('sales_case_id')
                ->nullable()
                ->after('customer_id')
                ->constrained('sales_cases')
                ->nullOnDelete();
            $table->unique('sales_case_id');
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropUnique(['sales_case_id']);
            $table->dropForeign(['sales_case_id']);
            $table->dropColumn('sales_case_id');
        });
    }
};
