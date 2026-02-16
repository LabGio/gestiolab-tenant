<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Scadenza;
use App\Services\Accounting\AccountingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $query = Scadenza::query()->with('receivedInvoice');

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
                    });
            });
        }

        $scadenze = $query->orderBy('data_scadenza')->paginate($perPage)->withQueryString();

        return view('accounting.scadenze.index', compact('scadenze', 'status', 'search', 'perPage'));
    }

    public function pay(Request $request, Scadenza $scadenza): RedirectResponse
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'data_pagamento' => 'nullable|date',
            'metodo' => 'nullable|string|max:50',
            'strumento' => 'nullable|string|max:50',
            'riferimento' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:500',
        ]);

        $invoice = $scadenza->receivedInvoice;
        if (!$invoice) {
            return back()->with('error', 'Scadenza non collegata a una fattura passiva.');
        }

        $service = new AccountingService();

        $service->registerPaymentForReceivedInvoice($invoice, (float) $request->amount, [
            'data_pagamento' => $request->get('data_pagamento') ?: now()->toDateString(),
            'metodo' => $request->get('metodo'),
            'strumento' => $request->get('strumento'),
            'riferimento' => $request->get('riferimento'),
            'note' => $request->get('note'),
        ]);

        return back()->with('success', 'Pagamento registrato e scadenza aggiornata.');
    }
}
