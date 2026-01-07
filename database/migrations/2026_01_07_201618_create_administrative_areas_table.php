<?php
// database/migrations/xxxx_xx_xx_xxxxxx_create_administrative_areas_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrative_areas', function (Blueprint $table) {
            $table->unsignedInteger('id')->autoIncrement();
            $table->unsignedInteger('region_id')->nullable();
            $table->unsignedInteger('country_id');
            $table->string('code', 10)->nullable()->comment('Codice provincia (es: "MI" per Milano)');
            $table->string('name', 100);
            $table->string('type', 50)->nullable()->comment('Tipo (province, county, district, etc.)');
            $table->timestamps();

            $table->foreign('region_id')
                ->references('id')
                ->on('administrative_regions')
                ->onDelete('set null');

            $table->foreign('country_id')
                ->references('id')
                ->on('countries')
                ->onDelete('cascade');

            $table->index('country_id', 'idx_area_country');
            $table->index('region_id', 'idx_area_region');
            $table->index('code', 'idx_area_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('administrative_areas');
    }
};
