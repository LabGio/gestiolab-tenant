<?php
// database/migrations/xxxx_xx_xx_xxxxxx_create_administrative_regions_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrative_regions', function (Blueprint $table) {
            $table->unsignedInteger('id')->autoIncrement();
            $table->unsignedInteger('country_id');
            $table->string('code', 20)->nullable()->comment('Codice regione (es: "LOM" per Lombardia)');
            $table->string('name', 100);
            $table->string('type', 50)->nullable()->comment('Tipo (region, state, province, canton, etc.)');
            $table->timestamps();

            $table->foreign('country_id')
                ->references('id')
                ->on('countries')
                ->onDelete('cascade');

            $table->index('country_id', 'idx_region_country');
            $table->index('code', 'idx_region_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('administrative_regions');
    }
};
