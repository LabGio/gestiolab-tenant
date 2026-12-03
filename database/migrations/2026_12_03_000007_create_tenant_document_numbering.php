<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_document_numbering', function (Blueprint $table) {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->restrictOnDelete();
            $table->unsignedSmallInteger('start_year');
            $table->unsignedInteger('invoice_start');
            $table->unsignedInteger('credit_note_start');
            $table->unsignedInteger('ddt_start');
            $table->unsignedInteger('quote_start');
            $table->unsignedInteger('order_start');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_document_numbering');
    }
};
