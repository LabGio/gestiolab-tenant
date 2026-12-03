<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ddt;
use App\Models\Invoice;
use App\Models\Pagamento;
use App\Models\Product;
use App\Models\Scadenza;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FinancialDashboardService;
use App\Services\InventoryStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\LegacyBusinessTestCase as TestCase;

class FinancialInventorySubjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_summary_uses_actual_receipts_and_open_schedule_balances(): void
    {
        $invoice = Invoice::factory()->create([
            'invoice_date' => now()->toDateString(),
            'total' => 120,
            'status' => 'sent',
        ]);

        Scadenza::query()->create([
            'invoice_id' => $invoice->id,
            'data_scadenza' => now()->subDay()->toDateString(),
            'importo' => 120,
            'importo_pagato' => 40,
            'stato' => 'partial',
        ]);

        Pagamento::query()->create([
            'invoice_id' => $invoice->id,
            'data_pagamento' => now()->toDateString(),
            'importo' => 40,
            'metodo' => 'bonifico',
        ]);

        $summary = app(FinancialDashboardService::class)->summarize(
            now()->copy()->startOfMonth(),
            now()->copy()->startOfYear(),
            now()
        );

        $this->assertSame(120.0, $summary['mtd']['revenue']);
        $this->assertSame(40.0, $summary['mtd']['cash_in']);
        $this->assertSame(80.0, $summary['open']['receivables']);
        $this->assertSame(80.0, $summary['open']['overdue_receivables']);
    }

    public function test_delivery_updates_inventory_once_and_reverses_when_ddt_is_reopened(): void
    {
        $product = Product::factory()->create([
            'stock' => 0,
            'tracks_stock' => true,
        ]);
        $inventory = app(InventoryStockService::class);
        $inventory->recordOpeningStock($product, 10, null);

        $ddt = Ddt::factory()->create(['status' => 'delivered']);
        $ddt->items()->create([
            'product_id' => $product->id,
            'quantity' => 4,
            'price' => 5,
            'subtotal' => 20,
        ]);

        $inventory->syncDeliveredDdt($ddt);
        $this->assertSame('6.000', $product->fresh()->stock);

        $inventory->syncDeliveredDdt($ddt);
        $this->assertSame('6.000', $product->fresh()->stock);

        $product->update(['tracks_stock' => false]);
        $ddt->update(['status' => 'confirmed']);
        $inventory->syncDeliveredDdt($ddt);
        $this->assertSame('10.000', $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'ddt_id' => $ddt->id,
            'direction' => 'in',
            'reason' => 'ddt_reversal',
        ]);
    }

    public function test_delivery_is_rejected_without_changing_inventory_when_stock_is_insufficient(): void
    {
        $product = Product::factory()->create([
            'stock' => 0,
            'tracks_stock' => true,
        ]);
        $inventory = app(InventoryStockService::class);
        $inventory->recordOpeningStock($product, 2, null);

        $ddt = Ddt::factory()->create(['status' => 'delivered']);
        $ddt->items()->create([
            'product_id' => $product->id,
            'quantity' => 3,
            'price' => 5,
            'subtotal' => 15,
        ]);

        try {
            $inventory->syncDeliveredDdt($ddt);
            $this->fail('La consegna con giacenza insufficiente avrebbe dovuto essere rifiutata.');
        } catch (ValidationException) {
            $this->assertSame('2.000', $product->fresh()->stock);
            $this->assertDatabaseMissing('stock_movements', [
                'ddt_id' => $ddt->id,
                'direction' => 'out',
            ]);
        }
    }

    public function test_manual_inventory_movements_and_counts_update_stock_and_ledger(): void
    {
        $product = Product::factory()->create([
            'stock' => 0,
            'tracks_stock' => true,
        ]);
        $inventory = app(InventoryStockService::class);
        $inventory->recordOpeningStock($product, 2, null);

        $user = User::factory()->create();
        $this->actingAs($user)
            ->get(route('stock-movements.index'))
            ->assertOk()
            ->assertSee('Magazzino');
        $this->post(route('stock-movements.store'), [
            'product_id' => $product->id,
            'operation' => 'in',
            'quantity' => 3.25,
            'notes' => 'Carico',
        ])->assertRedirect(route('stock-movements.index'));

        $inventory->applyManualMovement($product, 'out', 1.5, 'Scarico', null);
        $inventory->applyManualMovement($product, 'count', 4.125, 'Conteggio', null);

        $this->assertSame('4.125', $product->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'direction' => 'in',
            'quantity' => 0.375,
            'reason' => 'inventory_count',
            'notes' => 'Conteggio',
        ]);
    }

    public function test_customer_and_supplier_routes_update_the_same_subject_without_losing_roles(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('subjects.store'), [
            'company_name' => 'Cliente Fornitore SRL',
            'vat_number' => '12345678901',
            'email' => 'amministrazione@example.it',
            'status' => 'ACTIVE',
            'customer_code' => 'C-001',
            'is_customer' => '1',
            'is_supplier' => '1',
        ])->assertRedirect();

        $subjectId = Customer::query()->where('company_name', 'Cliente Fornitore SRL')->value('id');
        $this->assertNotNull($subjectId);
        $this->assertTrue(Supplier::query()->whereKey($subjectId)->exists());

        $this->put(route('customers.update', $subjectId), [
            'company_name' => 'Cliente Fornitore SRL',
            'vat_number' => '12345678901',
            'email' => 'amministrazione@example.it',
            'status' => 'ACTIVE',
            'customer_code' => 'C-001',
        ])->assertRedirect(route('customers.index'));

        $this->put(route('suppliers.update', $subjectId), [
            'company_name' => 'Cliente Fornitore SRL',
            'vat_number' => '12345678901',
            'email' => 'amministrazione@example.it',
            'status' => 'ACTIVE',
        ])->assertRedirect(route('suppliers.show', $subjectId));

        $this->assertDatabaseHas('subjects', [
            'id' => $subjectId,
            'is_customer' => true,
            'is_supplier' => true,
        ]);
    }
}
