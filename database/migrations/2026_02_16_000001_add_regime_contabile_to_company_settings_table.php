<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            // Regime contabile aziendale: semplificata (cassa) / ordinaria (competenza + partita doppia)
            $table->string('regime_contabile')->nullable()->after('tax_regime')->index();
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropIndex(['regime_contabile']);
            $table->dropColumn('regime_contabile');
        });
    }
};
