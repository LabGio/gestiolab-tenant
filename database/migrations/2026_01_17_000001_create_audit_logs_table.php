<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->timestamp('created_at')->useCurrent();

            $table->string('level', 32);
            $table->string('message', 255);
            $table->string('channel', 64)->nullable();

            $table->json('context')->nullable();

            $table->index(['created_at']);
            $table->index(['level']);
            $table->index(['channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
