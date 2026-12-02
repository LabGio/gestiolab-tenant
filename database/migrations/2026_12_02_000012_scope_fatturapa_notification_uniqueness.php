<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fatturapa_notifications', function (Blueprint $table) {
            $table->dropUnique('fatturapa_notifications_fatturapa_notification_id_unique');
            $table->unique(['tenant_id', 'fatturapa_notification_id'], 'fatturapa_notifications_tenant_id_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('fatturapa_notifications')->whereNotNull('fatturapa_notification_id')
            ->select('fatturapa_notification_id')->groupBy('fatturapa_notification_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Impossibile ripristinare unicità globale: identificativi FatturaPA duplicati tra tenant.');
        }

        Schema::table('fatturapa_notifications', function (Blueprint $table) {
            $table->dropUnique('fatturapa_notifications_tenant_id_unique');
            $table->unique('fatturapa_notification_id', 'fatturapa_notifications_fatturapa_notification_id_unique');
        });
    }
};
