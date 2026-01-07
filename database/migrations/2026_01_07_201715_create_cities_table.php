<?php
// database/migrations/xxxx_xx_xx_xxxxxx_create_cities_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->unsignedInteger('id')->autoIncrement();
            $table->unsignedInteger('area_id')->nullable()->comment('Provincia/area amministrativa');
            $table->unsignedInteger('region_id')->nullable()->comment('Regione/stato');
            $table->unsignedInteger('country_id');
            $table->string('name', 100);
            $table->string('normalized_name', 100)->nullable()->comment('Nome normalizzato per ricerche');
            $table->timestamps();

            $table->foreign('area_id')
                ->references('id')
                ->on('administrative_areas')
                ->onDelete('set null');

            $table->foreign('region_id')
                ->references('id')
                ->on('administrative_regions')
                ->onDelete('set null');

            $table->foreign('country_id')
                ->references('id')
                ->on('countries')
                ->onDelete('cascade');

            $table->index('country_id', 'idx_city_country');
            $table->index('area_id', 'idx_city_area');
            $table->index('name', 'idx_city_name');
            $table->index('normalized_name', 'idx_city_normalized');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cities');
    }
};
