<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\PianoDeiConti;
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

        return view('accounting.conti.create', compact('company', 'piano', 'parents'));
    }

    public function store(Request $request): RedirectResponse
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $data = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:asset,liability,equity,revenue,expense',
            'parent_id' => 'nullable|exists:conti,id',
            'is_postable' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
        ]);

        $data['piano_dei_conti_id'] = $piano->id;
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

        return view('accounting.conti.edit', compact('company', 'piano', 'conto', 'parents'));
    }

    public function update(Request $request, Conto $conto): RedirectResponse
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        abort_unless($conto->piano_dei_conti_id === $piano->id, 404);

        $data = $request->validate([
            'code' => 'required|string|max:50',
            'name' => 'required|string|max:255',
            'type' => 'required|string|in:asset,liability,equity,revenue,expense',
            'parent_id' => 'nullable|exists:conti,id',
            'is_postable' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
        ]);

        $data['is_postable'] = (bool) ($data['is_postable'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        $conto->update($data);

        return redirect()->route('accounting.piano-dei-conti.index')
            ->with('success', 'Conto aggiornato: ' . $conto->code . ' - ' . $conto->name);
    }
}
