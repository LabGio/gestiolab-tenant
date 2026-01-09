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
        Schema::create('company_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_setting_id')->constrained()->onDelete('cascade');

            // Tipo di indirizzo
            $table->enum('type', [
                'legal',      // Sede legale
                'operational', // Sede operativa
                'warehouse',   // Magazzino
                'administrative', // Sede amministrativa
                'billing',     // Indirizzo di fatturazione
                'shipping',    // Indirizzo di spedizione
                'other'        // Altro
            ]);

            // Label personalizzata
            $table->string('label')->nullable(); // es: "Magazzino Milano", "Ufficio Roma"

            // Dati indirizzo
            $table->string('address'); // Via e numero civico
            $table->string('address_line_2')->nullable(); // Scala, interno, ecc.
            $table->string('city');
            $table->string('province', 2)->nullable();
            $table->string('postal_code', 10);
            $table->string('country', 2)->default('IT');

            // Contatti specifici per questa sede
            $table->string('phone')->nullable();
            $table->string('email')->nullable();

            // Flags
            $table->boolean('is_default')->default(false); // Indirizzo predefinito
            $table->boolean('is_active')->default(true);

            // Note
            $table->text('notes')->nullable();

            $table->timestamps();

            // Indici
            $table->index(['company_setting_id', 'type']);
            $table->index('is_default');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('company_addresses');
    }
};
