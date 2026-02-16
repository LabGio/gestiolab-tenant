<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conti', function (Blueprint $table) {
            $table->id();

            $table->foreignId('piano_dei_conti_id')
                ->constrained('piani_dei_conti')
                ->cascadeOnDelete();

            // Struttura gerarchica opzionale (conto mastro / sottoconto)
            $table->foreignId('parent_id')->nullable()->constrained('conti')->nullOnDelete();

            $table->string('code'); // es. 2000
            $table->string('name');

            // asset, liability, equity, revenue, expense
            $table->string('type');

            // Se false è un conto di raggruppamento (non movimentabile)
            $table->boolean('is_postable')->default(true);

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(['piano_dei_conti_id', 'code']);
            $table->index(['piano_dei_conti_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conti');
    }
};
