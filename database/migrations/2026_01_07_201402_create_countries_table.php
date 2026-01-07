<?php
// database/migrations/xxxx_xx_xx_xxxxxx_create_countries_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->unsignedInteger('id')->autoIncrement();
            $table->char('code', 2)->unique()->comment('ISO 3166-1 alpha-2');
            $table->string('name', 100);
            $table->string('phone_code', 10)->nullable();
            $table->timestamps();

            $table->index('code', 'idx_country_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('countries');
    }
};
