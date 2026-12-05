<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\CompanyAddress;
use App\Models\TenantAssistanceSettings;
use App\Services\CompanyService;
use App\Services\TenantCompanyLogo;
use App\Support\ItalianTaxId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CompanySettingController extends Controller
{
    protected $companyService;

    public function __construct(CompanyService $companyService)
    {
        $this->companyService = $companyService;
    }

    /**
     * Display company settings.
     */
    public function index()
    {
        $company = $this->companyService->getActiveCompany();
        $addresses = $this->companyService->getAllAddresses();

        return view('company.index', compact('company', 'addresses'));
    }

    public function editAssistance()
    {
        return view('company.assistance', [
            'settings' => TenantAssistanceSettings::current(),
            'labels' => TenantAssistanceSettings::LABELS,
        ]);
    }

    public function updateAssistance(Request $request)
    {
        $validated = $request->validate(TenantAssistanceSettings::rules());
        TenantAssistanceSettings::current()->update($validated);

        return redirect()->route('company.assistance.edit')->with('success', 'Impostazioni assistenza aggiornate.');
    }

    /**
     * Show the form for editing company settings.
     */
    public function edit()
    {
        $company = $this->companyService->getActiveCompany();

        if (!$company) {
            // Create default company if not exists
            $company = CompanySetting::create([
                'company_name' => 'La Tua Azienda',
                'is_active' => true,
            ]);
        }

        $taxRegimeOptions = CompanySetting::taxRegimeOptions();

        return view('company.edit', compact('company', 'taxRegimeOptions'));
    }

    /**
     * Update company settings.
     */
    public function update(Request $request)
    {
        $request->merge([
            'vat_number' => ItalianTaxId::normalizeVat($request->input('vat_number')),
            'tax_code' => ItalianTaxId::normalizeTaxCode($request->input('tax_code')),
        ]);

        $rules = [
            'company_name' => 'required|string|max:255',
            'vat_number' => ['nullable', 'string', 'max:255', 'regex:/^\d{11}$/'],
            'tax_code' => 'nullable|string|max:255',
            'legal_form' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'mobile' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|url|max:255',
            'pec' => 'nullable|email|max:255',
            'sdi_code' => 'nullable|string|size:7',
            'rea_number' => 'nullable|string|max:255',
            'rea_office' => 'nullable|string|max:2',
            'share_capital' => 'nullable|numeric|min:0',
            'share_capital_status' => 'nullable|in:fully_paid,partially_paid',
            'in_liquidation' => 'boolean',
            'tax_regime' => 'nullable|string|in:' . implode(',', array_keys(CompanySetting::taxRegimeOptions())),
            'bank_name' => 'nullable|string|max:255',
            'iban' => 'nullable|string|max:34',
            'swift_bic' => 'nullable|string|max:11',
            'invoice_footer' => 'nullable|string',
            'quote_footer' => 'nullable|string',
            'payment_terms' => 'nullable|string',
            'notes' => 'nullable|string',
            'logo' => 'nullable|image|max:2048',
            'remove_logo' => 'nullable|boolean',
        ];

        if (app(\App\Services\TenantFeatures::class)->enabled('accounting')) {
            $rules['regime_contabile'] = 'nullable|string|in:semplificata,ordinaria';
        }

        $validated = $request->validate($rules);
        $removeLogo = (bool) $request->boolean('remove_logo');
        unset($validated['remove_logo']);

        if ($request->hasFile('logo') || $removeLogo) {
            $company = $this->companyService->getActiveCompany();
            if (!$company) {
                throw new \RuntimeException('Impostazioni aziendali non disponibili.');
            }
            $oldPath = TenantCompanyLogo::diskPath($company->logo_path);
            $newPath = null;

            if ($request->hasFile('logo')) {
                $newPath = $request->file('logo')->store(TenantCompanyLogo::directory(), 'public');
                if (!$newPath || !Storage::disk('public')->exists($newPath)) {
                    return redirect()->route('company.edit')
                        ->withErrors(['logo' => 'Impossibile salvare il logo sul server: verifica i permessi di scrittura della cartella storage/app/public.'])
                        ->withInput();
                }
            }

            $validated['logo_path'] = $newPath ? 'storage/'.$newPath : null;
            $saved = false;
            try {
                $this->companyService->updateCompanySettings($validated);
                $saved = true;
            } finally {
                if (!$saved && $newPath && !Storage::disk('public')->delete($newPath)) {
                    throw new \RuntimeException('Impossibile eliminare il nuovo logo dopo il salvataggio fallito.');
                }
            }
            if ($oldPath && !Storage::disk('public')->delete($oldPath)) {
                throw new \RuntimeException('Impossibile eliminare il logo precedente.');
            }
        } else {
            $this->companyService->updateCompanySettings($validated);
        }

        return redirect()->route('company.index')
            ->with('success', 'Impostazioni aziendali aggiornate con successo.');
    }

    /**
     * Show the form for creating a new address.
     */
    public function createAddress()
    {
        return view('company.addresses.create');
    }

    /**
     * Store a new address.
     */
    public function storeAddress(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:legal,operational,warehouse,administrative,billing,shipping,other',
            'label' => 'nullable|string|max:255',
            'address' => 'required|string|max:255',
            'address_line_2' => 'nullable|string|max:255',
            'city' => 'required|string|max:255',
            'province' => 'nullable|string|size:2',
            'postal_code' => 'required|string|max:10',
            'country' => 'required|string|size:2',
            'phone' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $this->companyService->saveAddress($validated);

        return redirect()->route('company.index')
            ->with('success', 'Indirizzo aggiunto con successo.');
    }

    /**
     * Show the form for editing an address.
     */
    public function editAddress(CompanyAddress $address)
    {
        return view('company.addresses.edit', compact('address'));
    }

    /**
     * Update an address.
     */
    public function updateAddress(Request $request, CompanyAddress $address)
    {
        $validated = $request->validate([
            'type' => 'required|in:legal,operational,warehouse,administrative,billing,shipping,other',
            'label' => 'nullable|string|max:255',
            'address' => 'required|string|max:255',
            'address_line_2' => 'nullable|string|max:255',
            'city' => 'required|string|max:255',
            'province' => 'nullable|string|size:2',
            'postal_code' => 'required|string|max:10',
            'country' => 'required|string|size:2',
            'phone' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $this->companyService->saveAddress($validated, $address->id);

        return redirect()->route('company.index')
            ->with('success', 'Indirizzo aggiornato con successo.');
    }

    /**
     * Delete an address.
     */
    public function destroyAddress(CompanyAddress $address)
    {
        try {
            $this->companyService->deleteAddress($address->id);

            return redirect()->route('company.index')
                ->with('success', 'Indirizzo eliminato con successo.');
        } catch (\Exception $e) {
            return redirect()->route('company.index')
                ->with('error', 'Errore durante l\'eliminazione dell\'indirizzo: ' . $e->getMessage());
        }
    }

    /**
     * Set an address as default.
     */
    public function setDefaultAddress(CompanyAddress $address)
    {
        $address->setAsDefault();
        $this->companyService->clearCache();

        return redirect()->route('company.index')
            ->with('success', 'Indirizzo predefinito aggiornato.');
    }
}

