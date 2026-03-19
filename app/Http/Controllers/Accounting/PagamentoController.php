<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Pagamento;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PagamentoController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index(Request $request): View
    {
        $perPage = (int) $request->get('per_page', 25);
        $search = $request->get('search');

        $query = Pagamento::query()->with(['receivedInvoice', 'invoice.customer', 'scadenze', 'primaNota']);

        if (is_string($search) && trim($search) !== '') {
            $s = trim($search);
            $query->where(function ($q) use ($s) {
                $q->where('metodo', 'like', "%{$s}%")
                    ->orWhere('strumento', 'like', "%{$s}%")
                    ->orWhere('riferimento', 'like', "%{$s}%")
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

        $pagamenti = $query->latest('data_pagamento')->paginate($perPage)->withQueryString();

        return view('accounting.pagamenti.index', compact('pagamenti', 'search', 'perPage'));
    }
}
