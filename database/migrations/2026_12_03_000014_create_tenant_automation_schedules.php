<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_automation_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('automation', 40);
            $table->string('last_slot', 40)->nullable();
            $table->uuid('pending_token')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'automation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_automation_schedules');
    }
};
