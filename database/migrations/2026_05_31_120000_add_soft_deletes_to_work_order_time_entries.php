<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order_time_entries', function (Blueprint $table) {
            if (!Schema::hasColumn('work_order_time_entries', 'deleted_at')) {
                $table->softDeletes()->after('updated_at');
                $table->index(['work_order_id', 'deleted_at'], 'wo_time_entries_work_order_deleted_idx');
                $table->index(['worker_id', 'deleted_at'], 'wo_time_entries_worker_deleted_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_order_time_entries', function (Blueprint $table) {
            if (Schema::hasColumn('work_order_time_entries', 'deleted_at')) {
                $table->dropIndex('wo_time_entries_work_order_deleted_idx');
                $table->dropIndex('wo_time_entries_worker_deleted_idx');
                $table->dropSoftDeletes();
            }
        });
    }
};
