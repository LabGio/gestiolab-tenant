<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropForeign(['sales_case_id']);
            $table->dropUnique('quotes_sales_case_id_unique');
            $table->index('sales_case_id', 'quotes_sales_case_id_index');
            $table->unsignedInteger('version_number')->default(1)->after('sales_case_id');
            $table->foreignId('parent_quote_id')
                ->nullable()
                ->after('version_number')
                ->constrained('quotes')
                ->nullOnDelete();
            $table->unique(['sales_case_id', 'version_number'], 'quotes_sales_case_version_unique');
            $table->foreign('sales_case_id')->references('id')->on('sales_cases')->nullOnDelete();
        });

        Schema::table('sales_cases', function (Blueprint $table) {
            $table->foreignId('current_quote_id')
                ->nullable()
                ->after('product_id')
                ->constrained('quotes')
                ->nullOnDelete();
        });

        DB::table('quotes')
            ->whereNotNull('sales_case_id')
            ->orderBy('id')
            ->select(['id', 'sales_case_id'])
            ->get()
            ->each(function ($quote): void {
                DB::table('sales_cases')
                    ->where('id', $quote->sales_case_id)
                    ->update(['current_quote_id' => $quote->id]);
            });
    }

    public function down(): void
    {
        Schema::table('sales_cases', function (Blueprint $table) {
            $table->dropForeign(['current_quote_id']);
            $table->dropColumn('current_quote_id');
        });

        Schema::table('quotes', function (Blueprint $table) {
            $table->dropForeign(['sales_case_id']);
            $table->dropUnique('quotes_sales_case_version_unique');
            $table->dropForeign(['parent_quote_id']);
            $table->dropIndex('quotes_sales_case_id_index');
            $table->dropColumn(['version_number', 'parent_quote_id']);
            $table->unique('sales_case_id');
            $table->foreign('sales_case_id')->references('id')->on('sales_cases')->nullOnDelete();
        });
    }
};
