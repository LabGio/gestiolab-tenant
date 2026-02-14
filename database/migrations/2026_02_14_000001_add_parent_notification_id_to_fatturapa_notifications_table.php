<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fatturapa_notifications', function (Blueprint $table) {
            $table->foreignId('parent_notification_id')
                ->nullable()
                ->after('received_invoice_id')
                ->constrained('fatturapa_notifications')
                ->nullOnDelete();

            $table->index('parent_notification_id');
        });
    }

    public function down(): void
    {
        Schema::table('fatturapa_notifications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_notification_id');
        });
    }
};
