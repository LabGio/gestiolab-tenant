<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RELATIONS = [
        'codici_iva' => [
            'conto_iva_debito_id' => 'conti',
            'conto_iva_credito_id' => 'conti',
            'conto_vendite_id' => 'conti',
            'conto_acquisti_id' => 'conti',
            'conto_indetraibile_id' => 'conti',
        ],
        'conti' => ['default_codice_iva_id' => 'codici_iva'],
        'movimenti_contabili' => ['codice_iva_id' => 'codici_iva'],
        'invoice_items' => ['codice_iva_id' => 'codici_iva'],
        'received_invoice_lines' => ['codice_iva_id' => 'codici_iva'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('La migrazione dei codici IVA richiede MySQL.');
        }

        if (DB::table('codici_iva')->exists()) {
            throw new RuntimeException('Impossibile isolare i codici IVA condivisi esistenti: risolvere i dati prima della migrazione.');
        }

        Schema::table('codici_iva', function (Blueprint $table) {
            $table->dropUnique('codici_iva_code_unique');
            $table->foreignId('tenant_id')->after('id')->constrained('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'code'], 'codici_iva_tenant_code_unique');
            $table->unique(['id', 'tenant_id'], 'tenant_ref_codici_iva');
        });

        Schema::table('conti', function (Blueprint $table) {
            $table->dropUnique('conti_system_key_unique');
            $table->unique(['tenant_id', 'system_key'], 'conti_tenant_system_key_unique');
        });

        foreach (self::RELATIONS as $child => $relations) {
            foreach ($relations as $column => $parent) {
                Schema::table($child, function (Blueprint $table) use ($child, $column, $parent) {
                    $table->foreign([$column, 'tenant_id'], $this->foreignName($child, $column))
                        ->references(['id', 'tenant_id'])->on($parent)
                        ->restrictOnDelete()->restrictOnUpdate();
                });
            }
        }
    }

    public function down(): void
    {
        if (DB::table('codici_iva')->select('code')->groupBy('code')->havingRaw('COUNT(*) > 1')->exists()
            || DB::table('conti')->whereNotNull('system_key')->select('system_key')->groupBy('system_key')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Impossibile ripristinare unicità globale: codici IVA o chiavi di sistema duplicate tra tenant.');
        }

        foreach (self::RELATIONS as $child => $relations) {
            foreach ($relations as $column => $parent) {
                Schema::table($child, function (Blueprint $table) use ($child, $column) {
                    $table->dropForeign($this->foreignName($child, $column));
                });
            }
        }

        Schema::table('codici_iva', function (Blueprint $table) {
            $table->dropUnique('tenant_ref_codici_iva');
            $table->dropForeign(['tenant_id']);
            $table->dropUnique('codici_iva_tenant_code_unique');
            $table->dropColumn('tenant_id');
            $table->unique('code', 'codici_iva_code_unique');
        });

        Schema::table('conti', function (Blueprint $table) {
            $table->dropUnique('conti_tenant_system_key_unique');
            $table->unique('system_key', 'conti_system_key_unique');
        });
    }

    private function foreignName(string $table, string $column): string
    {
        return 'tenant_fk_' . substr(hash('sha256', "$table.$column"), 0, 20);
    }
};
