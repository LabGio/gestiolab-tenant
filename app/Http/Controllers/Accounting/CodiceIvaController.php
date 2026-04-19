<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CodiceIva;
use App\Models\CompanySetting;
use App\Models\PianoDeiConti;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CodiceIvaController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index(): View
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);
        $codiciIva = CodiceIva::query()
            ->with(['contoVendite', 'contoAcquisti', 'contoIvaDebito', 'contoIvaCredito', 'contoIndetraibile'])
            ->orderBy('scope')
            ->orderBy('code')
            ->get();

        return view('accounting.codici-iva.index', compact('company', 'piano', 'codiciIva'));
    }

    public function create(): View
    {
        [$company, $piano, $conti, $specialRules, $scopeOptions] = $this->buildFormData();

        return view('accounting.codici-iva.create', compact('company', 'piano', 'conti', 'specialRules', 'scopeOptions'));
    }

    public function store(Request $request): RedirectResponse
    {
        $codiceIva = CodiceIva::query()->create($this->validateRequest($request));

        return redirect()->route('accounting.codici-iva.index')
            ->with('success', 'Codice IVA creato: ' . $codiceIva->code);
    }

    public function edit(CodiceIva $codiceIva): View
    {
        [$company, $piano, $conti, $specialRules, $scopeOptions] = $this->buildFormData();

        return view('accounting.codici-iva.edit', compact('company', 'piano', 'conti', 'codiceIva', 'specialRules', 'scopeOptions'));
    }

    public function update(Request $request, CodiceIva $codiceIva): RedirectResponse
    {
        $codiceIva->update($this->validateRequest($request, $codiceIva));

        return redirect()->route('accounting.codici-iva.index')
            ->with('success', 'Codice IVA aggiornato: ' . $codiceIva->code);
    }

    private function buildFormData(): array
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);
        $conti = $piano->conti()->where('is_postable', true)->orderBy('code')->get(['id', 'code', 'name']);

        $specialRules = [
            CodiceIva::SPECIAL_RULE_ORDINARY => 'Ordinaria',
            CodiceIva::SPECIAL_RULE_SPLIT_PAYMENT => 'Split payment',
            CodiceIva::SPECIAL_RULE_REVERSE_CHARGE => 'Reverse charge',
        ];

        $scopeOptions = [
            CodiceIva::SCOPE_SALE => 'Vendite',
            CodiceIva::SCOPE_PURCHASE => 'Acquisti',
            CodiceIva::SCOPE_BOTH => 'Entrambi',
        ];

        return [$company, $piano, $conti, $specialRules, $scopeOptions];
    }

    private function validateRequest(Request $request, ?CodiceIva $codiceIva = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('codici_iva', 'code')->ignore($codiceIva?->id)],
            'description' => ['required', 'string', 'max:255'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'nature' => ['nullable', 'string', 'max:20'],
            'scope' => ['required', Rule::in([CodiceIva::SCOPE_SALE, CodiceIva::SCOPE_PURCHASE, CodiceIva::SCOPE_BOTH])],
            'special_rule' => ['required', Rule::in([
                CodiceIva::SPECIAL_RULE_ORDINARY,
                CodiceIva::SPECIAL_RULE_SPLIT_PAYMENT,
                CodiceIva::SPECIAL_RULE_REVERSE_CHARGE,
            ])],
            'conto_iva_debito_id' => ['nullable', 'integer', 'exists:conti,id'],
            'conto_iva_credito_id' => ['nullable', 'integer', 'exists:conti,id'],
            'conto_vendite_id' => ['nullable', 'integer', 'exists:conti,id'],
            'conto_acquisti_id' => ['nullable', 'integer', 'exists:conti,id'],
            'conto_indetraibile_id' => ['nullable', 'integer', 'exists:conti,id'],
            'detraibilita_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['nature'] = isset($data['nature']) && trim((string) $data['nature']) !== '' ? trim((string) $data['nature']) : null;
        $data['rate'] = round((float) $data['rate'], 2);
        $data['detraibilita_percent'] = array_key_exists('detraibilita_percent', $data)
            ? round((float) $data['detraibilita_percent'], 2)
            : 100;
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        return $data;
    }
}
