<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\PianoDeiConti;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PianoDeiContiController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index(Request $request): View
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $showOnlyActive = $request->boolean('solo_attivi');
        $search = trim((string) $request->query('q', ''));

        $conti = $piano->conti()
            ->with(['parent', 'defaultCodiceIva'])
            ->when($showOnlyActive, fn ($query) => $query->where('is_active', true))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->orderBy('code')
            ->get();

        return view('accounting.piano-dei-conti.index', compact('company', 'piano', 'conti', 'showOnlyActive', 'search'));
    }
}
