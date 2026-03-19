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
        $type = $request->get('type', 'all');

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

        return view('accounting.scadenze.index', compact('scadenze', 'status', 'search', 'perPage', 'type'));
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

        if ((float) $request->amount > (float) $scadenza->residuo) {
            return back()->with('error', 'L\'importo supera il residuo della scadenza selezionata.');
        }

        $service = new AccountingService();

        $payload = [
            'data_pagamento' => $request->get('data_pagamento') ?: now()->toDateString(),
            'metodo' => $request->get('metodo'),
            'strumento' => $request->get('strumento'),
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
