<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Esegue le migrazioni.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_code',20)->unique();
            $table->string('company_name',100)->index('idx_company_name');
            $table->string('vat_number',20)->nullable()->index('idx_vat_number');
            $table->string('tax_code',16)->nullable();
            $table->enum('customer_type', ['COMPANY','FREELANCE','PRIVATE'])->default('COMPANY')->index('idx_customer_type');
            $table->enum('status', ['ACTIVE','INACTIVE','SUSPENDED'])->default('ACTIVE')->index('idx_status');
            $table->integer('payment_terms')->default(30);
            $table->decimal('credit_limit',15,2)->default(0.00);
            $table->string('currency_code',3)->default('EUR');
            $table->text('notes')->nullable();
            $table->string('email',100)->unique();
            $table->string('phone',20)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();



        });
    }

    /**
     * Annulla le migrazioni.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
