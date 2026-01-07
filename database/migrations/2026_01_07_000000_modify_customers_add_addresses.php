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
         //
        // Rinominare `name` in `company_name` e adattare la lunghezza
        DB::statement("ALTER TABLE `customers` CHANGE `name` `company_name` VARCHAR(100) NOT NULL;");

        // Assicurarsi che email e phone abbiano le dimensioni desiderate
        DB::statement("ALTER TABLE `customers` CHANGE `email` `email` VARCHAR(100) NOT NULL;");
        DB::statement("ALTER TABLE `customers` CHANGE `phone` `phone` VARCHAR(20) NULL;");

        // Rimuovere la colonna `address` perché gli indirizzi saranno su tabella separata
        DB::statement("ALTER TABLE `customers` DROP COLUMN `address`;");

        // Aggiungere nuove colonne richieste
        DB::statement("ALTER TABLE `customers` ADD COLUMN `customer_code` VARCHAR(20) NOT NULL AFTER `id`;");
        DB::statement("ALTER TABLE `customers` ADD COLUMN `vat_number` VARCHAR(20) NULL AFTER `company_name`;");
        DB::statement("ALTER TABLE `customers` ADD COLUMN `tax_code` VARCHAR(16) NULL AFTER `vat_number`;");
        DB::statement("ALTER TABLE `customers` ADD COLUMN `customer_type` ENUM('COMPANY','FREELANCE','PRIVATE') NOT NULL DEFAULT 'COMPANY' AFTER `tax_code`;");
        DB::statement("ALTER TABLE `customers` ADD COLUMN `status` ENUM('ACTIVE','INACTIVE','SUSPENDED') NOT NULL DEFAULT 'ACTIVE' AFTER `customer_type`;");
        DB::statement("ALTER TABLE `customers` ADD COLUMN `payment_terms` INT DEFAULT 30 AFTER `status`;");
        DB::statement("ALTER TABLE `customers` ADD COLUMN `credit_limit` DECIMAL(15,2) DEFAULT 0.00 AFTER `payment_terms`;");
        DB::statement("ALTER TABLE `customers` ADD COLUMN `currency_code` VARCHAR(3) DEFAULT 'EUR' AFTER `credit_limit`;");
        DB::statement("ALTER TABLE `customers` ADD COLUMN `notes` TEXT NULL AFTER `currency_code`;");
        DB::statement("ALTER TABLE `customers` ADD COLUMN `created_by` BIGINT UNSIGNED NULL AFTER `updated_at`;");

        // Indici e vincoli
        DB::statement("ALTER TABLE `customers` ADD UNIQUE KEY `uk_customer_code` (`customer_code`);");
        DB::statement("ALTER TABLE `customers` ADD INDEX `idx_vat_number` (`vat_number`);");
        DB::statement("ALTER TABLE `customers` ADD INDEX `idx_company_name` (`company_name`);");
        DB::statement("ALTER TABLE `customers` ADD INDEX `idx_customer_type` (`customer_type`);");
        DB::statement("ALTER TABLE `customers` ADD INDEX `idx_status` (`status`);");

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

            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('cascade');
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

            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('cascade');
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

        // Rimuovere indici aggiunti da questa migration (se esistono)
        DB::statement("ALTER TABLE `customers` DROP INDEX `uk_customer_code`;");
        DB::statement("ALTER TABLE `customers` DROP INDEX `idx_vat_number`;");
        DB::statement("ALTER TABLE `customers` DROP INDEX `idx_company_name`;");
        DB::statement("ALTER TABLE `customers` DROP INDEX `idx_customer_type`;");
        DB::statement("ALTER TABLE `customers` DROP INDEX `idx_status`;");

        // Rimuovere le colonne aggiunte
        DB::statement("ALTER TABLE `customers` DROP COLUMN `customer_code`, DROP COLUMN `vat_number`, DROP COLUMN `tax_code`, DROP COLUMN `customer_type`, DROP COLUMN `status`, DROP COLUMN `payment_terms`, DROP COLUMN `credit_limit`, DROP COLUMN `currency_code`, DROP COLUMN `notes`, DROP COLUMN `created_by`;");

        // Ripristinare la colonna address e i nomi/tipi originali delle colonne modificate
        DB::statement("ALTER TABLE `customers` ADD COLUMN `address` VARCHAR(255) NULL AFTER `phone`;");
        DB::statement("ALTER TABLE `customers` CHANGE `company_name` `name` VARCHAR(255) NOT NULL;");
        DB::statement("ALTER TABLE `customers` CHANGE `email` `email` VARCHAR(255) NOT NULL;");
        DB::statement("ALTER TABLE `customers` CHANGE `phone` `phone` VARCHAR(255) NULL;");
    }
};
