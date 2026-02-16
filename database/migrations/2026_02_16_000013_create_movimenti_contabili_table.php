<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimenti_contabili', function (Blueprint $table) {
            $table->id();

            $table->foreignId('prima_nota_id')
                ->constrained('prima_note')
                ->cascadeOnDelete();

            $table->foreignId('conto_id')
                ->constrained('conti')
                ->restrictOnDelete();

            // dare / avere
            $table->string('sezione');

            $table->decimal('importo', 15, 2);

            // Facoltativi ma utili per analisi IVA/costi
            $table->decimal('aliquota_iva', 5, 2)->nullable();
            $table->decimal('imponibile', 15, 2)->nullable();
            $table->decimal('iva', 15, 2)->nullable();

            $table->string('descrizione')->nullable();
            $table->json('meta')->nullable();

            $table->timestamps();

            $table->index(['prima_nota_id', 'sezione']);
            $table->index(['conto_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimenti_contabili');
    }
};
