<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'piani_dei_conti',
            'conti',
            'prima_note',
            'movimenti_contabili',
            'scadenze',
            'pagamenti',
            'pagamento_scadenza',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->foreignId('tenant_id')->nullable()->after('id')
                    ->constrained('tenants')->restrictOnDelete();

                $indexColumns = match ($tableName) {
                    'piani_dei_conti' => ['tenant_id', 'company_setting_id'],
                    'conti' => ['tenant_id', 'piano_dei_conti_id'],
                    'prima_note' => ['tenant_id', 'company_setting_id'],
                    'movimenti_contabili' => ['tenant_id', 'prima_nota_id'],
                    'scadenze' => ['tenant_id', 'company_setting_id'],
                    'pagamenti' => ['tenant_id', 'company_setting_id'],
                    'pagamento_scadenza' => ['tenant_id', 'pagamento_id'],
                };

                $table->index($indexColumns, $tableName . '_tenant_index');
            });
        }

        Schema::table('conti', function (Blueprint $table) {
            $table->unique(['tenant_id', 'piano_dei_conti_id', 'code'], 'conti_tenant_piano_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('conti', function (Blueprint $table) {
            $table->dropUnique('conti_tenant_piano_code_unique');
        });

        foreach ([
            'piani_dei_conti',
            'conti',
            'prima_note',
            'movimenti_contabili',
            'scadenze',
            'pagamenti',
            'pagamento_scadenza',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropIndex($tableName . '_tenant_index');
                $table->dropConstrainedForeignId('tenant_id');
            });
        }
    }
};
