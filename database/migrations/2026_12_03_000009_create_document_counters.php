<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('document_type', 32);
            $table->unsignedSmallInteger('document_year');
            $table->string('series', 32);
            $table->unsignedBigInteger('next_number');
            $table->unique(['tenant_id', 'document_type', 'document_year', 'series'], 'document_counters_scope_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_counters');
    }
};
