<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\CompanyAddress;
use App\Models\User;
use App\Services\CompanyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanySettingTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $companyService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->companyService = app(CompanyService::class);
    }

    public function test_can_create_company_with_addresses(): void
    {
        $company = CompanySetting::factory()->create([
            'company_name' => 'Test Company',
            'vat_number' => 'IT12345678901',
            'is_active' => true,
        ]);

        CompanyAddress::factory()->count(3)->create([
            'company_setting_id' => $company->id,
        ]);

        $this->assertDatabaseHas('company_settings', [
            'company_name' => 'Test Company',
            'vat_number' => 'IT12345678901',
        ]);

        $this->assertCount(3, $company->addresses);
    }

    public function test_can_get_active_company(): void
    {
        CompanySetting::factory()->create([
            'company_name' => 'Active Company',
            'is_active' => true,
        ]);

        CompanySetting::factory()->create([
            'company_name' => 'Inactive Company',
            'is_active' => false,
        ]);

        $activeCompany = $this->companyService->getActiveCompany();

        $this->assertNotNull($activeCompany);
        $this->assertEquals('Active Company', $activeCompany->company_name);
    }

    public function test_can_set_default_address(): void
    {
        $company = CompanySetting::factory()->create(['is_active' => true]);

        $address1 = CompanyAddress::factory()->create([
            'company_setting_id' => $company->id,
            'is_default' => true,
        ]);

        $address2 = CompanyAddress::factory()->create([
            'company_setting_id' => $company->id,
            'is_default' => false,
        ]);

        // Set address2 as default
        $address2->setAsDefault();

        $address1->refresh();
        $address2->refresh();

        $this->assertFalse($address1->is_default);
        $this->assertTrue($address2->is_default);
    }

    public function test_can_get_legal_address(): void
    {
        $company = CompanySetting::factory()->create(['is_active' => true]);

        CompanyAddress::factory()->create([
            'company_setting_id' => $company->id,
            'type' => 'operational',
        ]);

        $legalAddress = CompanyAddress::factory()->create([
            'company_setting_id' => $company->id,
            'type' => 'legal',
            'label' => 'Sede Legale',
        ]);

        $retrievedAddress = $this->companyService->getLegalAddress();

        $this->assertNotNull($retrievedAddress);
        $this->assertEquals('legal', $retrievedAddress->type);
        $this->assertEquals('Sede Legale', $retrievedAddress->label);
    }

    public function test_full_address_attribute(): void
    {
        $address = CompanyAddress::factory()->create([
            'address' => 'Via Roma, 123',
            'address_line_2' => 'Scala A',
            'postal_code' => '20121',
            'city' => 'Milano',
            'province' => 'MI',
            'country' => 'IT',
        ]);

        $fullAddress = $address->full_address;

        $this->assertStringContainsString('Via Roma, 123', $fullAddress);
        $this->assertStringContainsString('Scala A', $fullAddress);
        $this->assertStringContainsString('20121 Milano (MI)', $fullAddress);
    }

    public function test_company_data_for_pdf(): void
    {
        $company = CompanySetting::factory()->create([
            'company_name' => 'PDF Test Company',
            'legal_form' => 'SRL',
            'vat_number' => 'IT12345678901',
            'bank_name' => 'Banca Test',
            'iban' => 'IT60X0542811101000000123456',
            'swift_bic' => 'TESTITMM',
            'share_capital' => 10000,
            'share_capital_status' => 'fully_paid',
            'in_liquidation' => false,
            'invoice_footer' => 'Condizioni di vendita',
            'is_active' => true,
        ]);

        CompanyAddress::factory()->legal()->create([
            'company_setting_id' => $company->id,
        ]);

        $pdfData = $this->companyService->getCompanyDataForPdf();

        $this->assertArrayHasKey('name', $pdfData);
        $this->assertArrayHasKey('address', $pdfData);
        $this->assertArrayHasKey('vat_number', $pdfData);
        $this->assertEquals('PDF Test Company', $pdfData['name']);
        $this->assertSame('SRL', $pdfData['legal_form']);
        $this->assertEquals('IT12345678901', $pdfData['vat_number']);
        $this->assertSame('Banca Test', $pdfData['bank_name']);
        $this->assertSame('IT60X0542811101000000123456', $pdfData['iban']);
        $this->assertSame('TESTITMM', $pdfData['swift_bic']);
        $this->assertSame('fully_paid', $pdfData['share_capital_status']);
        $this->assertSame('Condizioni di vendita', $pdfData['invoice_footer']);
    }

    public function test_company_data_for_electronic_invoice(): void
    {
        $company = CompanySetting::factory()->create([
            'company_name' => 'Invoice Test Company',
            'vat_number' => 'IT12345678901',
            'tax_code' => '12345678901',
            'sdi_code' => 'ABCDEFG',
            'pec' => 'test@pec.it',
            'is_active' => true,
        ]);

        $legalAddress = CompanyAddress::factory()->legal()->create([
            'company_setting_id' => $company->id,
            'address' => 'Via Test, 1',
            'city' => 'Milano',
            'postal_code' => '20121',
            'province' => 'MI',
        ]);

        $invoiceData = $this->companyService->getCompanyDataForElectronicInvoice();

        $this->assertEquals('Invoice Test Company', $invoiceData['denominazione']);
        $this->assertEquals('Via Test, 1', $invoiceData['indirizzo']);
        $this->assertEquals('Milano', $invoiceData['comune']);
        $this->assertEquals('ABCDEFG', $invoiceData['codice_destinatario']);
        $this->assertEquals('test@pec.it', $invoiceData['pec_destinatario']);
    }

    public function test_company_service_cache(): void
    {
        CompanySetting::factory()->create([
            'company_name' => 'Cache Test',
            'is_active' => true,
        ]);

        // First call - should cache
        $company1 = $this->companyService->getActiveCompany();

        // Second call - should return from cache
        $company2 = $this->companyService->getActiveCompany();

        $this->assertEquals($company1->id, $company2->id);

        // Clear cache
        $this->companyService->clearCache();

        // After clear, should fetch fresh
        $company3 = $this->companyService->getActiveCompany();

        $this->assertEquals($company1->id, $company3->id);
    }
}
