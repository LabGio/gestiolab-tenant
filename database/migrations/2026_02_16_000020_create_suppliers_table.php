<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('company_name', 150)->index('idx_suppliers_company_name');
            $table->string('vat_number', 20)->nullable()->unique('uq_suppliers_vat_number');
            $table->string('tax_code', 16)->nullable()->index('idx_suppliers_tax_code');
            $table->text('address')->nullable();
            $table->string('email', 100)->nullable()->index('idx_suppliers_email');
            $table->string('phone', 20)->nullable();
            $table->integer('payment_terms')->default(30);
            $table->enum('status', ['ACTIVE', 'INACTIVE'])->default('ACTIVE')->index('idx_suppliers_status');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
