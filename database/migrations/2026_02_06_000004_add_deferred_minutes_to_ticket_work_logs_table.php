<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_work_logs', function (Blueprint $table) {
            $table->integer('deferred_minutes')
                ->default(0)
                ->after('extra_minutes')
                ->comment('Minuti extra non fatturati: saranno scalati dal prossimo rinnovo');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_work_logs', function (Blueprint $table) {
            $table->dropColumn('deferred_minutes');
        });
    }
};
