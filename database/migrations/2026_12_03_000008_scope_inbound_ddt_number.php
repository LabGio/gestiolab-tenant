<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbound_ddts', function (Blueprint $table) {
            $table->dropUnique('inbound_ddts_tenant_document_unique');
            $table->unsignedSmallInteger('document_year')->storedAs('year(`document_date`)');
            $table->unique(
                ['tenant_id', 'principal_customer_id', 'document_year', 'document_number'],
                'inbound_ddts_principal_year_number_unique'
            );
        });
    }

    public function down(): void
    {
        $duplicates = DB::table('inbound_ddts')
            ->select('tenant_id', 'document_number')
            ->groupBy('tenant_id', 'document_number')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        if ($duplicates) {
            throw new RuntimeException('Impossibile ripristinare il vecchio vincolo: numeri DDT duplicati nel tenant.');
        }

        Schema::table('inbound_ddts', function (Blueprint $table) {
            $table->dropUnique('inbound_ddts_principal_year_number_unique');
            $table->dropColumn('document_year');
            $table->unique(['tenant_id', 'document_number'], 'inbound_ddts_tenant_document_unique');
        });
    }
};
