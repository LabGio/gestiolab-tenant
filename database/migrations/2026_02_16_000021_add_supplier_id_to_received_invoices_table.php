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
                ->constrained('subjects')->nullOnDelete();
            $table->index('supplier_id', 'idx_received_invoices_supplier_id');
        });

        // Backfill best-effort: crea Subjects (ruolo supplier) a partire dai dati denormalizzati.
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
                    $existing = DB::table('subjects')
                        ->where('is_supplier', true)
                        ->where('vat_number', $vat)
                        ->first();
                    if ($existing) {
                        $supplierId = $existing->id;
                    } else {
                        $supplierId = DB::table('subjects')->insertGetId([
                            'company_name' => $name,
                            'vat_number' => $vat,
                            'address' => $address,
                            'payment_terms' => 30,
                            'status' => 'ACTIVE',
                            'is_customer' => false,
                            'is_supplier' => true,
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
                $existing = DB::table('subjects')
                    ->where('is_supplier', true)
                    ->whereNull('vat_number')
                    ->where('company_name', $name)
                    ->first();

                if ($existing) {
                    $supplierId = $existing->id;
                } else {
                    $supplierId = DB::table('subjects')->insertGetId([
                        'company_name' => $name,
                        'vat_number' => null,
                        'address' => $address,
                        'payment_terms' => 30,
                        'status' => 'ACTIVE',
                        'is_customer' => false,
                        'is_supplier' => true,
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
