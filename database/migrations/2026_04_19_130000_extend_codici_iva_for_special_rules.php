<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('codici_iva', function (Blueprint $table) {
            if (!Schema::hasColumn('codici_iva', 'special_rule')) {
                $table->string('special_rule', 30)->default('ordinary')->after('scope');
            }

            if (!Schema::hasColumn('codici_iva', 'conto_indetraibile_id')) {
                $table->foreignId('conto_indetraibile_id')->nullable()->after('conto_acquisti_id')->constrained('conti')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('codici_iva', function (Blueprint $table) {
            if (Schema::hasColumn('codici_iva', 'conto_indetraibile_id')) {
                $table->dropConstrainedForeignId('conto_indetraibile_id');
            }

            if (Schema::hasColumn('codici_iva', 'special_rule')) {
                $table->dropColumn('special_rule');
            }
        });
    }
};
