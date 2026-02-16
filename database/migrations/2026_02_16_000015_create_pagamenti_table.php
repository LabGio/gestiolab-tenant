<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagamenti', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_setting_id')->nullable()
                ->constrained('company_settings')->nullOnDelete();

            // Se il pagamento nasce da una scadenza di fattura passiva
            $table->foreignId('received_invoice_id')->nullable()
                ->constrained('received_invoices')->nullOnDelete();

            // Per collegare rapidamente la registrazione di prima nota (pagamento)
            $table->foreignId('prima_nota_id')->nullable()
                ->constrained('prima_note')->nullOnDelete();

            $table->date('data_pagamento');
            $table->decimal('importo', 15, 2);

            // bonifico, contanti, carta, assegno...
            $table->string('metodo')->nullable();

            // banca/cassa (testo semplice, estendibile verso anagrafica conti bancari)
            $table->string('strumento')->nullable();

            $table->string('riferimento')->nullable(); // CRO/TRN/nota
            $table->text('note')->nullable();

            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['company_setting_id', 'data_pagamento']);
            $table->index(['received_invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagamenti');
    }
};
