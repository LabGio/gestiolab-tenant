<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('received_invoices', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('customer_id')
                ->constrained('suppliers')->nullOnDelete();
            $table->index('supplier_id', 'idx_received_invoices_supplier_id');
        });

        // Backfill best-effort: crea Suppliers a partire dai dati denormalizzati su received_invoices.
        // Evita di bloccare la migrazione se qualcosa non torna: sono dati storici.
        try {
            $rows = DB::table('received_invoices')
                ->select('supplier_vat', 'supplier_name', 'supplier_address')
                ->whereNotNull('supplier_name')
                ->where('supplier_name', '<>', '')
                ->distinct()
                ->get();

            foreach ($rows as $row) {
                $vat = isset($row->supplier_vat) ? trim((string) $row->supplier_vat) : '';
                $name = trim((string) $row->supplier_name);
                $address = isset($row->supplier_address) ? trim((string) $row->supplier_address) : null;

                $supplierId = null;

                if ($vat !== '') {
                    $existing = DB::table('suppliers')->where('vat_number', $vat)->first();
                    if ($existing) {
                        $supplierId = $existing->id;
                    } else {
                        $supplierId = DB::table('suppliers')->insertGetId([
                            'company_name' => $name,
                            'vat_number' => $vat,
                            'address' => $address,
                            'payment_terms' => 30,
                            'status' => 'ACTIVE',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    DB::table('received_invoices')
                        ->whereNull('supplier_id')
                        ->where('supplier_vat', $vat)
                        ->update(['supplier_id' => $supplierId]);

                    continue;
                }

                // Fallback: senza P.IVA, proviamo ad agganciare per ragione sociale.
                $existing = DB::table('suppliers')
                    ->whereNull('vat_number')
                    ->where('company_name', $name)
                    ->first();

                if ($existing) {
                    $supplierId = $existing->id;
                } else {
                    $supplierId = DB::table('suppliers')->insertGetId([
                        'company_name' => $name,
                        'vat_number' => null,
                        'address' => $address,
                        'payment_terms' => 30,
                        'status' => 'ACTIVE',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('received_invoices')
                    ->whereNull('supplier_id')
                    ->where(function ($q) use ($name) {
                        $q->whereNull('supplier_vat')->orWhere('supplier_vat', '');
                    })
                    ->where('supplier_name', $name)
                    ->update(['supplier_id' => $supplierId]);
            }
        } catch (\Throwable $e) {
            // no-op
        }
    }

    public function down(): void
    {
        Schema::table('received_invoices', function (Blueprint $table) {
            $table->dropIndex('idx_received_invoices_supplier_id');
            $table->dropConstrainedForeignId('supplier_id');
        });
    }
};
