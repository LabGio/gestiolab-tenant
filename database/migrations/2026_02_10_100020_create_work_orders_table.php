<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ddt_id')->constrained('ddts')->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('work_teams')->nullOnDelete();
            $table->string('status')->default('open');
            $table->text('job_description')->nullable();
            $table->text('internal_notes')->nullable();
            $table->text('customer_notes')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique('ddt_id');
            $table->index(['status', 'team_id']);
        });

        Schema::create('work_order_worker', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['work_order_id', 'worker_id']);
        });

        Schema::create('work_order_time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('minutes')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['work_order_id', 'worker_id']);
            $table->index(['worker_id', 'started_at']);
        });

        Schema::create('work_order_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->string('signed_by_name');
            $table->timestamp('signed_at');
            $table->string('signature_path');
            $table->string('signature_mime')->default('image/png');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->unique('work_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_signatures');
        Schema::dropIfExists('work_order_time_entries');
        Schema::dropIfExists('work_order_worker');
        Schema::dropIfExists('work_orders');
    }
};
