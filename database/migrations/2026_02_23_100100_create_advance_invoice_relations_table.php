<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advance_invoice_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_invoice_id')
                ->constrained('invoices')
                ->cascadeOnDelete();
            $table->foreignId('final_invoice_id')
                ->constrained('invoices')
                ->cascadeOnDelete();
            $table->decimal('amount_used', 10, 2);
            $table->timestamps();

            $table->unique('advance_invoice_id', 'air_advance_unique');
            $table->unique(['advance_invoice_id', 'final_invoice_id'], 'air_advance_final_unique');
            $table->index('final_invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_invoice_relations');
    }
};
