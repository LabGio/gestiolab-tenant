<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();

            // Dati aziendali base
            $table->string('company_name');
            $table->string('vat_number')->nullable(); // Partita IVA
            $table->string('tax_code')->nullable(); // Codice Fiscale
            $table->string('legal_form')->nullable(); // Forma giuridica (SRL, SPA, ecc.)

            // Contatti principali
            $table->string('phone')->nullable();
            $table->string('mobile')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();

            // Dati per fatturazione elettronica
            $table->string('pec')->nullable(); // PEC (Posta Elettronica Certificata)
            $table->string('sdi_code', 7)->nullable(); // Codice destinatario SDI (7 caratteri)
            $table->string('rea_number')->nullable(); // Numero REA
            $table->string('rea_office')->nullable(); // Ufficio REA
            $table->decimal('share_capital', 15, 2)->nullable(); // Capitale sociale
            $table->enum('share_capital_status', ['fully_paid', 'partially_paid'])->nullable();
            $table->boolean('in_liquidation')->default(false);

            // Regime fiscale
            $table->string('tax_regime')->nullable(); // RF01, RF02, ecc.

            // Dati bancari
            $table->string('bank_name')->nullable();
            $table->string('iban')->nullable();
            $table->string('swift_bic')->nullable();

            // Logo aziendale
            $table->string('logo_path')->nullable();

            // Informazioni aggiuntive per PDF
            $table->text('invoice_footer')->nullable(); // Piè di pagina fatture
            $table->text('quote_footer')->nullable(); // Piè di pagina preventivi
            $table->text('payment_terms')->nullable(); // Condizioni di pagamento standard

            // Note
            $table->text('notes')->nullable();

            // Solo un record attivo alla volta
            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
