<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\PianoDeiConti;
use Illuminate\View\View;

class PianoDeiContiController extends Controller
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

        $conti = $piano->conti()->with(['parent', 'defaultCodiceIva'])->orderBy('code')->get();

        return view('accounting.piano-dei-conti.index', compact('company', 'piano', 'conti'));
    }
}
