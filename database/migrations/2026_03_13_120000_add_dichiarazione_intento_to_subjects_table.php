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
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('dichiarazione_intento_protocollo', 50)->nullable()->after('phone');
            $table->date('dichiarazione_intento_data')->nullable()->after('dichiarazione_intento_protocollo');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn(['dichiarazione_intento_protocollo', 'dichiarazione_intento_data']);
        });
    }
};
