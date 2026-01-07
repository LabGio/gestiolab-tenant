<?php
// database/migrations/xxxx_xx_xx_xxxxxx_create_postal_codes_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('postal_codes', function (Blueprint $table) {
            $table->unsignedInteger('id')->autoIncrement();
            $table->unsignedInteger('city_id');
            $table->string('code', 20)->comment('CAP o codice postale internazionale');
            $table->boolean('is_primary')->default(false)->comment('CAP principale della città');
            $table->timestamps();

            $table->foreign('city_id')
                ->references('id')
                ->on('cities')
                ->onDelete('cascade');

            $table->unique(['code', 'city_id'], 'uniq_postal_code_city');
            $table->index('code', 'idx_postal_code');
            $table->index('city_id', 'idx_postal_city');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('postal_codes');
    }
};
