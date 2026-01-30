<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_work_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('ticket_id')
                  ->constrained()
                  ->cascadeOnDelete();

            $table->foreignId('user_id')
                  ->constrained()
                  ->cascadeOnDelete();

            $table->unsignedInteger('minutes');

            $table->integer('included_minutes')
                  ->default(0)
                  ->comment('Minuti scalati dall’abbonamento');

            $table->integer('extra_minutes')
                  ->default(0)
                  ->comment('Minuti extra fatturabili');

            $table->text('description')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_work_logs');
    }
}


?>
