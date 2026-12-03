<?php

namespace Tests\Unit;

use App\Models\Customer;
use App\Models\ProcessingType;
use App\Models\Product;
use App\Models\ThirdPartyPriceList;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ContoTerziService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContoTerziServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $tenant = Tenant::create(['name' => 'Azienda conto terzi test', 'status' => Tenant::STATUS_ACTIVE]);
        $account = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($account);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_get_prezzo_lavorazione_prefers_specific_processing_type_then_generic(): void
    {
        $service = app(ContoTerziService::class);

        $principal = Customer::factory()->create(['is_third_party_principal' => true]);
        $product = Product::factory()->create();
        $processingType = ProcessingType::create([
            'name' => 'Assemblaggio',
            'code' => 'ASSEMBLAGGIO',
            'is_active' => true,
        ]);

        $generic = ThirdPartyPriceList::create([
            'principal_customer_id' => $principal->id,
            'product_id' => $product->id,
            'processing_type_id' => null,
            'processing_type' => null,
            'unit_price' => 8.50,
            'currency' => 'EUR',
            'valid_from' => now()->subDays(2)->toDateString(),
            'valid_to' => null,
        ]);

        $specific = ThirdPartyPriceList::create([
            'principal_customer_id' => $principal->id,
            'product_id' => $product->id,
            'processing_type_id' => $processingType->id,
            'processing_type' => $processingType->name,
            'unit_price' => 12.90,
            'currency' => 'EUR',
            'valid_from' => now()->subDay()->toDateString(),
            'valid_to' => null,
        ]);

        $resolvedSpecific = $service->getPrezzoLavorazione(
            $principal->id,
            $product->id,
            $processingType->id,
            now()->toDateString()
        );

        $resolvedGeneric = $service->getPrezzoLavorazione(
            $principal->id,
            $product->id,
            null,
            now()->toDateString()
        );

        $this->assertNotNull($resolvedSpecific);
        $this->assertNotNull($resolvedGeneric);
        $this->assertEquals($specific->id, $resolvedSpecific->id);
        $this->assertEquals($generic->id, $resolvedGeneric->id);
    }

    public function test_registra_scarico_completes_inbound_ddt_when_fully_unloaded(): void
    {
        $service = app(ContoTerziService::class);

        $principal = Customer::factory()->create(['is_third_party_principal' => true]);
        $recipient = Customer::factory()->create();
        $product = Product::factory()->create(['selling_price' => 0]);

        $processingType = ProcessingType::create([
            'name' => 'Verniciatura',
            'code' => 'VERNICIATURA',
            'is_active' => true,
        ]);

        $service->aggiornaListino(
            $principal->id,
            $product->id,
            $processingType->id,
            25.00,
            now()->subDay()->toDateString(),
            null,
            'EUR',
            'Listino test'
        );

        $inbound = $service->creaDdtCarico(
            $principal->id,
            'DDT-123',
            now()->toDateString(),
            [
                [
                    'product_id' => $product->id,
                    'quantity' => 5,
                ],
            ],
            'Carico test'
        );

        $ddt = $service->registraScarico(
            $inbound->id,
            $recipient->id,
            now()->toDateString(),
            [
                [
                    'product_id' => $product->id,
                    'quantity' => 5,
                    'processing_type_id' => $processingType->id,
                ],
            ],
            ['status' => 'draft'],
            true
        );

        $inbound->refresh();
        $item = $ddt->items()->first();

        $this->assertEquals('third_party_outbound', $ddt->ddt_type);
        $this->assertEquals('completed', $inbound->status);
        $this->assertNotNull($item);
        $this->assertEquals($processingType->id, $item->processing_type_id);
        $this->assertEquals(25.00, (float) $item->price);
        $this->assertEquals(125.00, (float) $item->subtotal);
    }

    public function test_prepara_riga_scarico_throws_when_quantity_exceeds_availability(): void
    {
        $this->expectException(ValidationException::class);

        $service = app(ContoTerziService::class);

        $principal = Customer::factory()->create(['is_third_party_principal' => true]);
        $product = Product::factory()->create();

        $inbound = $service->creaDdtCarico(
            $principal->id,
            'DDT-456',
            now()->toDateString(),
            [
                [
                    'product_id' => $product->id,
                    'quantity' => 3,
                ],
            ]
        );

        $service->preparaRigaScarico(
            $inbound->id,
            $product->id,
            4,
            null,
            now()->toDateString()
        );
    }

    public function test_inbound_document_number_is_unique_per_principal_and_year(): void
    {
        $service = app(ContoTerziService::class);
        $principal = Customer::factory()->create(['is_third_party_principal' => true]);
        $otherPrincipal = Customer::factory()->create(['is_third_party_principal' => true]);
        $product = Product::factory()->create();
        $rows = [['product_id' => $product->id, 'quantity' => 1]];

        $first = $service->creaDdtCarico($principal->id, '  12/A  ', '2026-01-02', $rows);
        $this->assertSame('12/A', $first->document_number);
        $service->creaDdtCarico($otherPrincipal->id, '12/A', '2026-01-02', $rows);
        $service->creaDdtCarico($principal->id, '12/A', '2027-01-02', $rows);

        try {
            $service->creaDdtCarico($principal->id, '12/A', '2026-12-01', $rows);
            $this->fail('Il DDT duplicato deve essere rifiutato.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document_number', $exception->errors());
        }
        $this->assertSame(2, \App\Models\InboundDdt::where('principal_customer_id', $principal->id)->count());
    }
}
