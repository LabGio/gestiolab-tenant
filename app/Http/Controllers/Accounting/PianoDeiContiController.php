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
        $normalizedSearch = preg_replace('/\D/', '', $search);
        $matchingContoIds = collect();

        $contiQuery = $piano->conti()
            ->with(['parent', 'defaultCodiceIva'])
            ->when($showOnlyActive, fn ($query) => $query->where('is_active', true));

        if ($search === '') {
            $conti = $contiQuery->orderBy('code')->get();
        } else {
            $allConti = $contiQuery->orderBy('code')->get();
            $matchingContoIds = $allConti
                ->filter(function ($conto) use ($search, $normalizedSearch) {
                    return str_contains(mb_strtolower($conto->code), mb_strtolower($search))
                        || str_contains(mb_strtolower($conto->name), mb_strtolower($search))
                        || ($normalizedSearch !== '' && str_contains(preg_replace('/\D/', '', $conto->formatted_code), $normalizedSearch));
                })
                ->pluck('id');
            $contiById = $allConti->keyBy('id');
            $contiByParent = $allConti->groupBy(fn ($conto) => $conto->parent_id ?? 0);
            $visibleContoIds = $matchingContoIds->flip();
            $contiToProcess = $matchingContoIds->all();

            while ($contiToProcess !== []) {
                $contoId = array_pop($contiToProcess);
                $conto = $contiById->get($contoId);

                if (! $conto) {
                    continue;
                }

                if ($conto->parent_id && ! $visibleContoIds->has($conto->parent_id)) {
                    $visibleContoIds->put($conto->parent_id, true);
                    $contiToProcess[] = $conto->parent_id;
                }

                foreach ($contiByParent->get($conto->id, collect()) as $child) {
                    if (! $visibleContoIds->has($child->id)) {
                        $visibleContoIds->put($child->id, true);
                        $contiToProcess[] = $child->id;
                    }
                }
            }

            $conti = $allConti->filter(fn ($conto) => $visibleContoIds->has($conto->id))->values();
        }

        return view('accounting.piano-dei-conti.index', compact('company', 'piano', 'conti', 'showOnlyActive', 'search', 'matchingContoIds'));
    }
}
