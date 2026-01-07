<?php
// database/migrations/xxxx_xx_xx_xxxxxx_create_localities_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('localities', function (Blueprint $table) {
            $table->unsignedInteger('id')->autoIncrement();
            $table->unsignedInteger('city_id');
            $table->string('name', 100);
            $table->string('normalized_name', 100)->nullable();
            $table->string('postal_code', 20)->nullable()->comment('CAP specifico per la frazione');
            $table->timestamps();

            $table->foreign('city_id')
                ->references('id')
                ->on('cities')
                ->onDelete('cascade');

            $table->index('city_id', 'idx_locality_city');
            $table->index('name', 'idx_locality_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('localities');
    }
};
