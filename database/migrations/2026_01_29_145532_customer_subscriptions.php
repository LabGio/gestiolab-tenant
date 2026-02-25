<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_subscriptions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_id')
                  ->constrained('subjects')
                  ->cascadeOnDelete();

            $table->foreignId('subscription_id')
                  ->constrained()
                  ->cascadeOnDelete();

            $table->date('start_date');
            $table->date('end_date');

            $table->unsignedInteger('monthly_hours');
            $table->integer('remaining_minutes');

            $table->integer('negative_minutes_limit')
                  ->default(-120)
                  ->comment('Limite negativo consentito per l’abbonamento');

            $table->enum('status', ['active', 'expired', 'suspended'])
                  ->default('active');

            $table->timestamps();

            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_subscriptions');
    }
}
?>
