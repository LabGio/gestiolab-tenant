<?php

use App\Models\AgendaItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agenda_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('reason');
            $table->text('notes')->nullable();
            $table->timestamp('scheduled_at')->index();
            $table->timestamp('due_at')->nullable()->index();
            $table->string('status', 20)->default(AgendaItem::STATUS_OPEN)->index();
            $table->string('visibility_scope', 30)->default(AgendaItem::VISIBILITY_ADMIN_ONLY)->index();
            $table->foreignId('assigned_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('assigned_worker_id')->nullable()->constrained('workers')->nullOnDelete();
            $table->boolean('send_login_alert')->default(true);
            $table->boolean('send_email')->default(false);
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');
            $table->timestamps();

            $table->index(['assigned_agent_id', 'status']);
            $table->index(['assigned_worker_id', 'status']);
            $table->index(['visibility_scope', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_items');
    }
};
