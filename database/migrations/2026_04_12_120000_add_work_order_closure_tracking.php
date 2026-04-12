<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('work_orders', 'closed_at')) {
                $table->timestamp('closed_at')->nullable()->after('completed_at');
            }

            if (!Schema::hasColumn('work_orders', 'closed_by_type') && !Schema::hasColumn('work_orders', 'closed_by_id')) {
                $table->nullableMorphs('closed_by');
            }

            if (!Schema::hasColumn('work_orders', 'reopened_at')) {
                $table->timestamp('reopened_at')->nullable()->after('closed_by_id');
            }

            if (!Schema::hasColumn('work_orders', 'reopened_by_type') && !Schema::hasColumn('work_orders', 'reopened_by_id')) {
                $table->nullableMorphs('reopened_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $dropColumns = [];

            if (Schema::hasColumn('work_orders', 'closed_at')) {
                $dropColumns[] = 'closed_at';
            }

            if (Schema::hasColumn('work_orders', 'reopened_at')) {
                $dropColumns[] = 'reopened_at';
            }

            if (!empty($dropColumns)) {
                $table->dropColumn($dropColumns);
            }

            if (Schema::hasColumn('work_orders', 'closed_by_type') && Schema::hasColumn('work_orders', 'closed_by_id')) {
                $table->dropMorphs('closed_by');
            }

            if (Schema::hasColumn('work_orders', 'reopened_by_type') && Schema::hasColumn('work_orders', 'reopened_by_id')) {
                $table->dropMorphs('reopened_by');
            }
        });
    }
};
