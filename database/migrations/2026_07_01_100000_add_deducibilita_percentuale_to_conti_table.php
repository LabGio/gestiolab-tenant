<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conti', function (Blueprint $table) {
            if (!Schema::hasColumn('conti', 'deducibilita_percentuale')) {
                $table->decimal('deducibilita_percentuale', 5, 2)
                    ->default(0)
                    ->after('default_codice_iva_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('conti', function (Blueprint $table) {
            if (Schema::hasColumn('conti', 'deducibilita_percentuale')) {
                $table->dropColumn('deducibilita_percentuale');
            }
        });
    }
};
