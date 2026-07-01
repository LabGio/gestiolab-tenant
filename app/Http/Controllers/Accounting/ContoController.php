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

        return view('accounting.conti.create', $this->buildFormViewData($company, $piano));
    }

    public function store(\App\Http\Requests\StoreContoRequest $request): RedirectResponse
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $conto = Conto::create($this->buildPayload($request->validated(), $piano));

        return redirect()->route('accounting.piano-dei-conti.index')
            ->with('success', 'Conto creato: ' . $conto->code . ' - ' . $conto->name);
    }

    public function edit(Conto $conto): View
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        abort_unless($conto->piano_dei_conti_id === $piano->id, 404);

        abort_unless($conto->is_postable && (int) $conto->level >= 3, 404);

        $conto->loadMissing(['parent.parent']);

        return view('accounting.conti.edit', array_merge(
            $this->buildFormViewData($company, $piano),
            ['conto' => $conto]
        ));
    }

    public function update(\App\Http\Requests\UpdateContoRequest $request, Conto $conto): RedirectResponse
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        abort_unless($conto->piano_dei_conti_id === $piano->id, 404);

        abort_unless($conto->is_postable && (int) $conto->level >= 3, 404);

        $conto->update($this->buildPayload($request->validated(), $piano));

        return redirect()->route('accounting.piano-dei-conti.index')
            ->with('success', 'Conto aggiornato: ' . $conto->code . ' - ' . $conto->name);
    }

    public function children(Conto $mastro): JsonResponse
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        abort_unless($mastro->piano_dei_conti_id === $piano->id, 404);
        abort_unless((int) $mastro->level === 1 && $mastro->parent_id === null, 404);

        $children = Conto::query()
            ->where('piano_dei_conti_id', $piano->id)
            ->where('parent_id', $mastro->id)
            ->where('level', 2)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type']);

        return response()->json([
            'data' => $children,
        ]);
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

    private function buildFormViewData(?CompanySetting $company, PianoDeiConti $piano): array
    {
        $mastri = Conto::query()
            ->where('piano_dei_conti_id', $piano->id)
            ->where('level', 1)
            ->whereNull('parent_id')
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        $codiciIva = CodiceIva::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'description']);

        $systemKeys = array_keys((array) config('accounting.system_accounts', []));
        $childrenUrlTemplate = route('accounting.conti.children', ['mastro' => 0]);

        return compact('company', 'piano', 'mastri', 'codiciIva', 'systemKeys', 'childrenUrlTemplate');
    }

    private function buildPayload(array $data, PianoDeiConti $piano): array
    {
        $contoParent = Conto::query()
            ->where('piano_dei_conti_id', $piano->id)
            ->findOrFail($data['conto_parent_id']);

        return [
            'piano_dei_conti_id' => $piano->id,
            'parent_id' => $contoParent->id,
            'code' => $data['code'],
            'name' => $data['name'],
            'description' => $data['description'] ?: $data['name'],
            'type' => $data['type'],
            'level' => 3,
            'system_key' => $data['system_key'] !== '' ? $data['system_key'] : null,
            'default_codice_iva_id' => $data['default_codice_iva_id'] ?? null,
            'deducibilita_percentuale' => round((float) $data['deducibilita_percentuale'], 2),
            'is_postable' => true,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }
}
