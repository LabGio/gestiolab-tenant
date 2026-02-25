<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('invoice_id')
                ->nullable()
                ->constrained('invoices')
                ->nullOnDelete();

            $table->foreignId('customer_id')
                ->constrained('subjects')
                ->cascadeOnDelete();

            $table->string('credit_note_number')->nullable();
            $table->date('credit_note_date');

            $table->decimal('total', 10, 2)->default(0);
            $table->string('status')->default('draft');
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['credit_note_date']);
            $table->index(['credit_note_number']);
            $table->index(['invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
    }
};
