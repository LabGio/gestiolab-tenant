<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('codici_iva', function (Blueprint $table) {
            $table->id();

            $table->string('code', 20)->unique();
            $table->string('description');
            $table->decimal('rate', 5, 2)->default(0);
            $table->string('nature', 8)->nullable();
            $table->string('scope', 20)->default('both');

            $table->foreignId('conto_iva_debito_id')->nullable()
                ->constrained('conti')
                ->nullOnDelete();

            $table->foreignId('conto_iva_credito_id')->nullable()
                ->constrained('conti')
                ->nullOnDelete();

            $table->foreignId('conto_vendite_id')->nullable()
                ->constrained('conti')
                ->nullOnDelete();

            $table->foreignId('conto_acquisti_id')->nullable()
                ->constrained('conti')
                ->nullOnDelete();

            $table->decimal('detraibilita_percent', 5, 2)->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['scope', 'rate']);
            $table->index(['scope', 'nature']);
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('codici_iva');
    }
};
