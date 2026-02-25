<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Esegue le migrazioni.
     */
    public function up(): void
    {

        // Creazione tabella customer_contacts
        Schema::create('customer_contacts', function (Blueprint $table) {
            $table->id('contact_id');
            $table->unsignedBigInteger('customer_id');
            $table->enum('contact_type', ['PRIMARY', 'SECONDARY', 'BILLING', 'TECHNICAL'])->default('PRIMARY');
            $table->string('first_name', 50)->nullable();
            $table->string('last_name', 50)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('position', 200)->nullable();
            $table->boolean('is_default')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('customer_id')->references('id')->on('subjects')->onDelete('cascade');
            $table->index('customer_id', 'idx_customer_id');
            $table->index('email', 'idx_email');
            $table->index('is_default', 'idx_is_default');
        });

        // Creazione tabella addresses
        Schema::create('addresses', function (Blueprint $table) {
            $table->id('address_id');
            $table->unsignedBigInteger('customer_id');
            $table->enum('address_type', ['BILLING', 'SHIPPING', 'LEGAL', 'OPERATIVE'])->default('BILLING');
            $table->boolean('is_default')->default(false);
            $table->string('street', 100);
            $table->string('street_number', 10)->nullable();
            $table->string('additional_info', 100)->nullable();
            $table->string('zip_code', 10);
            $table->string('city', 50);
            $table->char('province', 2)->nullable();
            $table->char('country_code', 2)->default('IT');
            $table->boolean('is_foreign_address')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

                $table->foreign('customer_id')->references('id')->on('subjects')->onDelete('cascade');
            $table->index('customer_id', 'idx_customer_id');
               });
    }

    /**
     * Annulla le migrazioni.
     */
    public function down(): void
    {
        // Drop tables created in up()
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('customer_contacts');


    }
};
