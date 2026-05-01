<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agenda_item_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agenda_item_id')->constrained('agenda_items')->cascadeOnDelete();
            $table->unsignedInteger('offset_minutes');
            $table->timestamp('sent_email_at')->nullable()->index();
            $table->text('last_email_error')->nullable();
            $table->timestamps();

            $table->unique(['agenda_item_id', 'offset_minutes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_item_reminders');
    }
};
