<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\PrimaNota;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PrimaNotaController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index(Request $request): View
    {
        $perPage = (int) $request->get('per_page', 25);
        $tipo = $request->get('tipo');
        $search = $request->get('search');

        $query = PrimaNota::query()->with(['receivedInvoice', 'invoice.customer', 'movimenti.conto']);

        if (is_string($tipo) && $tipo !== '') {
            $query->where('tipo', $tipo);
        }

        if (is_string($search) && trim($search) !== '') {
            $s = trim($search);
            $query->where(function ($q) use ($s) {
                $q->where('descrizione', 'like', "%{$s}%")
                    ->orWhere('controparte_nome', 'like', "%{$s}%")
                    ->orWhere('controparte_piva', 'like', "%{$s}%")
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

        $primaNote = $query->latest('data_registrazione')->paginate($perPage)->withQueryString();

        $tipi = PrimaNota::query()->select('tipo')->distinct()->orderBy('tipo')->pluck('tipo');

        return view('accounting.prima-nota.index', compact('primaNote', 'tipo', 'search', 'perPage', 'tipi'));
    }

    public function show(PrimaNota $primaNota): View
    {
        $primaNota->loadMissing(['companySetting', 'receivedInvoice', 'invoice.customer', 'movimenti.conto']);
        $company = $primaNota->companySetting ?: CompanySetting::active();
        $showDoubleEntry = !($company?->usesSimplifiedAccountingView() ?? false);

        return view('accounting.prima-nota.show', compact('primaNota', 'showDoubleEntry'));
    }
}
