<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CodiceIva;
use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\PianoDeiConti;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContoController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function create(): View
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $parents = Conto::query()
            ->where('piano_dei_conti_id', $piano->id)
            ->orderBy('code')
            ->get();

        $codiciIva = CodiceIva::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'description']);
        $systemKeys = array_keys((array) config('accounting.system_accounts', []));

        return view('accounting.conti.create', compact('company', 'piano', 'parents', 'codiciIva', 'systemKeys'));
    }

    public function store(Request $request): RedirectResponse
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $data = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
            'type' => 'required|string|in:asset,liability,equity,revenue,expense',
            'parent_id' => 'nullable|exists:conti,id',
            'level' => 'nullable|integer|min:1|max:9',
            'system_key' => 'nullable|string|max:100',
            'default_codice_iva_id' => 'nullable|integer|exists:codici_iva,id',
            'is_postable' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
        ]);

        $data['piano_dei_conti_id'] = $piano->id;
        $data['description'] = $data['description'] ?? $data['name'];
        $data['level'] = $data['level'] ?? ($data['parent_id'] ? 5 : 4);
        $data['system_key'] = isset($data['system_key']) && trim((string) $data['system_key']) !== '' ? trim((string) $data['system_key']) : null;
        $data['is_postable'] = (bool) ($data['is_postable'] ?? true);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        $conto = Conto::create($data);

        return redirect()->route('accounting.piano-dei-conti.index')
            ->with('success', 'Conto creato: ' . $conto->code . ' - ' . $conto->name);
    }

    public function edit(Conto $conto): View
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        abort_unless($conto->piano_dei_conti_id === $piano->id, 404);

        $parents = Conto::query()
            ->where('piano_dei_conti_id', $piano->id)
            ->where('id', '!=', $conto->id)
            ->orderBy('code')
            ->get();

        $codiciIva = CodiceIva::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'description']);
        $systemKeys = array_keys((array) config('accounting.system_accounts', []));

        return view('accounting.conti.edit', compact('company', 'piano', 'conto', 'parents', 'codiciIva', 'systemKeys'));
    }

    public function update(Request $request, Conto $conto): RedirectResponse
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        abort_unless($conto->piano_dei_conti_id === $piano->id, 404);

        $data = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
            'type' => 'required|string|in:asset,liability,equity,revenue,expense',
            'parent_id' => 'nullable|exists:conti,id',
            'level' => 'nullable|integer|min:1|max:9',
            'system_key' => 'nullable|string|max:100',
            'default_codice_iva_id' => 'nullable|integer|exists:codici_iva,id',
            'is_postable' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
        ]);

        $data['description'] = $data['description'] ?? $data['name'];
        $data['level'] = $data['level'] ?? ($data['parent_id'] ? 5 : 4);
        $data['system_key'] = isset($data['system_key']) && trim((string) $data['system_key']) !== '' ? trim((string) $data['system_key']) : null;
        $data['is_postable'] = (bool) ($data['is_postable'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        $conto->update($data);

        return redirect()->route('accounting.piano-dei-conti.index')
            ->with('success', 'Conto aggiornato: ' . $conto->code . ' - ' . $conto->name);
    }

    public function toggleActive(Request $request, Conto $conto): RedirectResponse|JsonResponse
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        abort_unless($conto->piano_dei_conti_id === $piano->id, 404);

        $conto->update([
            'is_active' => ! $conto->is_active,
        ]);

        $redirectParams = [];

        if ($request->boolean('solo_attivi')) {
            $redirectParams['solo_attivi'] = 1;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'is_active' => $conto->is_active,
                'label' => $conto->is_active ? 'SI' : 'NO',
                'message' => 'Stato aggiornato per il conto: ' . $conto->code . ' - ' . $conto->name,
            ]);
        }

        return redirect()->route('accounting.piano-dei-conti.index', $redirectParams)
            ->with('success', 'Stato aggiornato per il conto: ' . $conto->code . ' - ' . $conto->name);
    }
}
