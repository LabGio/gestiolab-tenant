<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scadenze', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_setting_id')->nullable()
                ->constrained('company_settings')->nullOnDelete();

            $table->foreignId('received_invoice_id')->nullable()
                ->constrained('received_invoices')->nullOnDelete();

            // Per collegare rapidamente alla registrazione di prima nota (ricezione fattura)
            $table->foreignId('prima_nota_id')->nullable()
                ->constrained('prima_note')->nullOnDelete();

            $table->date('data_scadenza');

            $table->decimal('importo', 15, 2);
            $table->decimal('importo_pagato', 15, 2)->default(0);

            // open/partial/paid
            $table->string('stato')->default('open');

            $table->string('descrizione')->nullable();
            $table->json('meta')->nullable();

            $table->timestamps();

            $table->index(['company_setting_id', 'data_scadenza']);
            $table->index(['stato']);
            $table->index(['received_invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scadenze');
    }
};
