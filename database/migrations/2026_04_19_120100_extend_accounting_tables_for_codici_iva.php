<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conti', function (Blueprint $table) {
            if (!Schema::hasColumn('conti', 'description')) {
                $table->string('description')->nullable()->after('name');
            }

            if (!Schema::hasColumn('conti', 'level')) {
                $table->unsignedTinyInteger('level')->nullable()->after('type');
            }

            if (!Schema::hasColumn('conti', 'system_key')) {
                $table->string('system_key')->nullable()->after('level');
                $table->unique('system_key');
            }

            if (!Schema::hasColumn('conti', 'default_codice_iva_id')) {
                $table->foreignId('default_codice_iva_id')->nullable()->after('system_key')
                    ->constrained('codici_iva')
                    ->nullOnDelete();
            }
        });

        Schema::table('movimenti_contabili', function (Blueprint $table) {
            if (!Schema::hasColumn('movimenti_contabili', 'codice_iva_id')) {
                $table->foreignId('codice_iva_id')->nullable()->after('conto_id')
                    ->constrained('codici_iva')
                    ->nullOnDelete();
            }

            $table->index(['prima_nota_id', 'conto_id'], 'movimenti_contabili_prima_nota_conto_idx');
        });

        Schema::table('prima_note', function (Blueprint $table) {
            $table->index(['data_registrazione', 'tipo'], 'prima_note_data_tipo_idx');
            $table->index(['invoice_id', 'tipo'], 'prima_note_invoice_tipo_idx');
            $table->index(['received_invoice_id', 'tipo'], 'prima_note_received_tipo_idx');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            if (!Schema::hasColumn('invoice_items', 'conto_id')) {
                $table->foreignId('conto_id')->nullable()->after('product_id')
                    ->constrained('conti')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('invoice_items', 'codice_iva_id')) {
                $table->foreignId('codice_iva_id')->nullable()->after('conto_id')
                    ->constrained('codici_iva')
                    ->nullOnDelete();
            }

            $table->index(['invoice_id', 'conto_id'], 'invoice_items_invoice_conto_idx');
        });

        Schema::table('received_invoice_lines', function (Blueprint $table) {
            if (!Schema::hasColumn('received_invoice_lines', 'codice_iva_id')) {
                $table->foreignId('codice_iva_id')->nullable()->after('conto_id')
                    ->constrained('codici_iva')
                    ->nullOnDelete();
            }

            $table->index(['received_invoice_id', 'codice_iva_id'], 'received_invoice_lines_invoice_codice_iva_idx');
        });
    }

    public function down(): void
    {
        Schema::table('received_invoice_lines', function (Blueprint $table) {
            try {
                $table->dropIndex('received_invoice_lines_invoice_codice_iva_idx');
            } catch (\Throwable $e) {
                // noop
            }

            if (Schema::hasColumn('received_invoice_lines', 'codice_iva_id')) {
                try {
                    $table->dropForeign(['codice_iva_id']);
                } catch (\Throwable $e) {
                    // noop
                }

                $table->dropColumn('codice_iva_id');
            }
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            try {
                $table->dropIndex('invoice_items_invoice_conto_idx');
            } catch (\Throwable $e) {
                // noop
            }

            if (Schema::hasColumn('invoice_items', 'codice_iva_id')) {
                try {
                    $table->dropForeign(['codice_iva_id']);
                } catch (\Throwable $e) {
                    // noop
                }

                $table->dropColumn('codice_iva_id');
            }

            if (Schema::hasColumn('invoice_items', 'conto_id')) {
                try {
                    $table->dropForeign(['conto_id']);
                } catch (\Throwable $e) {
                    // noop
                }

                $table->dropColumn('conto_id');
            }
        });

        Schema::table('prima_note', function (Blueprint $table) {
            foreach (['prima_note_data_tipo_idx', 'prima_note_invoice_tipo_idx', 'prima_note_received_tipo_idx'] as $index) {
                try {
                    $table->dropIndex($index);
                } catch (\Throwable $e) {
                    // noop
                }
            }
        });

        Schema::table('movimenti_contabili', function (Blueprint $table) {
            try {
                $table->dropIndex('movimenti_contabili_prima_nota_conto_idx');
            } catch (\Throwable $e) {
                // noop
            }

            if (Schema::hasColumn('movimenti_contabili', 'codice_iva_id')) {
                try {
                    $table->dropForeign(['codice_iva_id']);
                } catch (\Throwable $e) {
                    // noop
                }

                $table->dropColumn('codice_iva_id');
            }
        });

        Schema::table('conti', function (Blueprint $table) {
            if (Schema::hasColumn('conti', 'default_codice_iva_id')) {
                try {
                    $table->dropForeign(['default_codice_iva_id']);
                } catch (\Throwable $e) {
                    // noop
                }

                $table->dropColumn('default_codice_iva_id');
            }

            if (Schema::hasColumn('conti', 'system_key')) {
                try {
                    $table->dropUnique(['system_key']);
                } catch (\Throwable $e) {
                    // noop
                }

                $table->dropColumn('system_key');
            }

            if (Schema::hasColumn('conti', 'level')) {
                $table->dropColumn('level');
            }

            if (Schema::hasColumn('conti', 'description')) {
                $table->dropColumn('description');
            }
        });
    }
};
