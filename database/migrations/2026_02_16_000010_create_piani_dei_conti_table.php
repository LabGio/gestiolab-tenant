<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('piani_dei_conti', function (Blueprint $table) {
            $table->id();

            // Estendibile a multi-azienda in futuro.
            $table->foreignId('company_setting_id')->nullable()
                ->constrained('company_settings')->nullOnDelete();

            $table->string('name');
            $table->string('code')->nullable(); // es. "STD" / "2026" / "LAB" ecc.
            $table->boolean('is_default')->default(true);
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['company_setting_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('piani_dei_conti');
    }
};
