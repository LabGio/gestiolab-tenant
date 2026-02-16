<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagamento_scadenza', function (Blueprint $table) {
            $table->id();

            $table->foreignId('pagamento_id')
                ->constrained('pagamenti')
                ->cascadeOnDelete();

            $table->foreignId('scadenza_id')
                ->constrained('scadenze')
                ->cascadeOnDelete();

            $table->decimal('importo_allocato', 15, 2);

            $table->timestamps();

            $table->unique(['pagamento_id', 'scadenza_id']);
            $table->index(['scadenza_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagamento_scadenza');
    }
};
