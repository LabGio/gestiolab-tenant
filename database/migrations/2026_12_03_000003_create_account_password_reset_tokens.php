<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('account_type', 32);
            $table->unsignedBigInteger('account_id');
            $table->string('token');
            $table->timestamp('created_at')->nullable();
            $table->foreign('email')->references('email')->on('account_email_registry')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_password_reset_tokens');
    }
};
