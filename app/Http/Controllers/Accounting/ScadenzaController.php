<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\PianoDeiConti;
use App\Models\Scadenza;
use App\Services\Accounting\AccountingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScadenzaController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index(Request $request): View
    {
        $perPage = (int) $request->get('per_page', 25);
        $status = $request->get('status', 'open');
        $search = $request->get('search');
        $type = $request->get('type', 'all');
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);
        $conti = $this->buildPostableAccountsForSelect($piano);

        $query = Scadenza::query()->with(['receivedInvoice', 'invoice.customer']);

        if ($type === 'customer') {
            $query->whereNotNull('invoice_id');
        } elseif ($type === 'supplier') {
            $query->whereNotNull('received_invoice_id');
        }

        if (is_string($status) && $status !== '') {
            if ($status === 'open') {
                $query->whereIn('stato', ['open', 'partial']);
            } else {
                $query->where('stato', $status);
            }
        }

        if (is_string($search) && trim($search) !== '') {
            $s = trim($search);
            $query->where(function ($q) use ($s) {
                $q->where('descrizione', 'like', "%{$s}%")
                    ->orWhereHas('receivedInvoice', function ($qq) use ($s) {
                        $qq->where('invoice_number', 'like', "%{$s}%")
                            ->orWhere('supplier_name', 'like', "%{$s}%")
                            ->orWhere('supplier_vat', 'like', "%{$s}%");
                    })
                    ->orWhereHas('invoice', function ($qq) use ($s) {
                        $qq->where('invoice_number', 'like', "%{$s}%")
                            ->orWhereHas('customer', function ($customerQuery) use ($s) {
                                $customerQuery->where('company_name', 'like', "%{$s}%")
                                    ->orWhere('vat_number', 'like', "%{$s}%")
                                    ->orWhere('tax_code', 'like', "%{$s}%");
                            });
                    });
            });
        }

        $scadenze = $query->orderBy('data_scadenza')->paginate($perPage)->withQueryString();

        return view('accounting.scadenze.index', compact('scadenze', 'status', 'search', 'perPage', 'type', 'conti'));
    }

    private function buildPostableAccountsForSelect(PianoDeiConti $piano)
    {
        $allConti = $piano->conti()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'parent_id', 'code', 'name', 'is_postable']);

        $contiById = $allConti->keyBy('id');
        $pathCache = [];

        $buildPath = function (int $contoId) use (&$buildPath, &$pathCache, $contiById): array {
            if (isset($pathCache[$contoId])) {
                return $pathCache[$contoId];
            }

            $conto = $contiById->get($contoId);
            if (! $conto) {
                return [];
            }

            $path = [];
            if ($conto->parent_id && $contiById->has($conto->parent_id)) {
                $path = $buildPath((int) $conto->parent_id);
            }

            $path[] = $conto->code . ' ' . $conto->name;

            return $pathCache[$contoId] = $path;
        };

        return $allConti
            ->filter(fn ($conto) => $conto->is_postable)
            ->map(function ($conto) use ($buildPath) {
                $path = $buildPath((int) $conto->id);
                $parentPath = array_slice($path, 0, -1);

                $conto->select_label = $conto->code . ' — ' . $conto->name;
                $conto->select_hint = empty($parentPath) ? null : implode(' > ', $parentPath);

                return $conto;
            })
            ->values();
    }

    public function pay(Request $request, Scadenza $scadenza): RedirectResponse
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'data_pagamento' => 'nullable|date',
            'metodo' => ['required', Rule::in(['bonifico', 'contanti', 'carta', 'assegno', 'sdd_rid', 'altro'])],
            'strumento_conto_id' => [
                'required',
                'integer',
                Rule::exists('conti', 'id')->where(fn ($query) => $query
                    ->where('piano_dei_conti_id', $piano->id)
                    ->where('is_active', true)
                    ->where('is_postable', true)),
            ],
            'riferimento' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:500',
        ]);

        $strumento = Conto::query()->findOrFail($request->integer('strumento_conto_id'));

        if ((float) $request->amount > (float) $scadenza->residuo) {
            return back()->with('error', 'L\'importo supera il residuo della scadenza selezionata.');
        }

        $service = new AccountingService();

        $payload = [
            'data_pagamento' => $request->get('data_pagamento') ?: now()->toDateString(),
            'metodo' => $request->get('metodo'),
            'strumento' => $strumento->code . ' — ' . $strumento->name,
            'riferimento' => $request->get('riferimento'),
            'note' => $request->get('note'),
        ];

        if ($scadenza->receivedInvoice) {
            $service->registerPaymentForReceivedInvoice($scadenza->receivedInvoice, (float) $request->amount, $payload, null, $scadenza);

            return back()->with('success', 'Pagamento registrato e scadenza aggiornata.');
        }

        if ($scadenza->invoice) {
            $service->registerReceiptForInvoice($scadenza->invoice, (float) $request->amount, $payload, null, $scadenza);

            return back()->with('success', 'Incasso registrato e scadenza aggiornata.');
        }

        return back()->with('error', 'Scadenza non collegata a un documento gestibile.');
    }
}
