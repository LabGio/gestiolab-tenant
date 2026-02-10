<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_teams', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('work_team_worker', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_team_id')->constrained('work_teams')->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['work_team_id', 'worker_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_team_worker');
        Schema::dropIfExists('work_teams');
    }
};
