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

        $conti = $piano->conti()
            ->with(['parent', 'defaultCodiceIva'])
            ->when($showOnlyActive, fn ($query) => $query->where('is_active', true))
            ->orderBy('code')
            ->get();

        return view('accounting.piano-dei-conti.index', compact('company', 'piano', 'conti', 'showOnlyActive'));
    }
}
