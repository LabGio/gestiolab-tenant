<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'work_teams', 'work_team_worker', 'work_orders', 'work_order_time_entries',
            'work_order_signatures', 'sales_cases', 'agenda_items', 'agenda_item_reminders',
            'tickets', 'ticket_work_logs',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->foreignId('tenant_id')->nullable()->after('id')
                    ->constrained('tenants')->restrictOnDelete();
                $table->index(['tenant_id'], $tableName . '_tenant_index');
            });
        }

        Schema::table('work_teams', function (Blueprint $table) {
            $table->dropUnique('work_teams_name_unique');
            $table->unique(['tenant_id', 'name'], 'work_teams_tenant_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('work_teams', function (Blueprint $table) {
            $table->dropUnique('work_teams_tenant_name_unique');
            $table->string('name')->unique();
        });

        foreach ([
            'work_teams', 'work_team_worker', 'work_orders', 'work_order_time_entries',
            'work_order_signatures', 'sales_cases', 'agenda_items', 'agenda_item_reminders',
            'tickets', 'ticket_work_logs',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropIndex($tableName . '_tenant_index');
                $table->dropConstrainedForeignId('tenant_id');
            });
        }
    }
};
