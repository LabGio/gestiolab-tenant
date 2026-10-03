<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ddts', 'work_order_id')) {
            Schema::table('ddts', function (Blueprint $table) {
                $table->foreignId('work_order_id')
                    ->nullable()
                    ->after('invoice_id')
                    ->constrained('work_orders')
                    ->nullOnDelete();
                $table->index('work_order_id');
            });
        }

        DB::table('work_orders')
            ->whereNotNull('ddt_id')
            ->orderBy('id')
            ->eachById(function (object $workOrder): void {
                DB::table('ddts')
                    ->where('id', $workOrder->ddt_id)
                    ->whereNull('work_order_id')
                    ->update(['work_order_id' => $workOrder->id]);
            });

        DB::table('work_orders')
            ->where('work_orderable_type', 'App\\Models\\Ddt')
            ->whereNotNull('work_orderable_id')
            ->orderBy('id')
            ->eachById(function (object $workOrder): void {
                DB::table('ddts')
                    ->where('id', $workOrder->work_orderable_id)
                    ->whereNull('work_order_id')
                    ->update(['work_order_id' => $workOrder->id]);
            });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('ddts', 'work_order_id')) {
            return;
        }

        Schema::table('ddts', function (Blueprint $table) {
            $table->dropForeign(['work_order_id']);
            $table->dropIndex(['work_order_id']);
            $table->dropColumn('work_order_id');
        });
    }
};
