<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_id')
                ->constrained('subjects')
                  ->cascadeOnDelete();

            $table->foreignId('customer_subscription_id')
                  ->constrained()
                  ->cascadeOnDelete();

            $table->string('title');
            $table->text('description')->nullable();

            $table->enum('status', ['open', 'in_progress', 'closed'])
                  ->default('open');

            $table->integer('worked_minutes')->default(0);

            $table->integer('extra_minutes')
                  ->default(0)
                  ->comment('Minuti extra oltre il monte ore dell’abbonamento');

            $table->timestamps();

            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
}
?>
