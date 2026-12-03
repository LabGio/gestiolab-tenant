<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_fatturapa_key_lock', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
        });
        DB::table('tenant_fatturapa_key_lock')->insert(['id' => 1]);

        Schema::create('tenant_fatturapa_settings', function (Blueprint $table) {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->restrictOnDelete();
            $table->text('api_key')->nullable();
            $table->uuid('key_version')->nullable();
            $table->boolean('polling_enabled');
            $table->unsignedInteger('polling_interval');
            $table->string('polling_timezone');
            $table->boolean('passive_enabled');
            $table->boolean('passive_auto_download');
            $table->boolean('passive_auto_process');
            $table->unsignedInteger('passive_archive_days');
            $table->boolean('notifications_enabled');
            $table->string('notification_email')->nullable();
            $table->boolean('paal_cache_enabled');
            $table->unsignedInteger('paal_cache_max_stale');
            $table->decimal('product_match_threshold', 5, 2);
            $table->unsignedInteger('product_match_cache_ttl');
            $table->string('xml_versione', 5);
            $table->string('xml_progressivo_invio', 10);
            $table->string('xml_codice_destinatario', 7);
            $table->string('xml_natura_zero', 4);
            $table->string('xml_sistema_emittente', 10);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_fatturapa_settings');
        Schema::dropIfExists('tenant_fatturapa_key_lock');
    }
};
