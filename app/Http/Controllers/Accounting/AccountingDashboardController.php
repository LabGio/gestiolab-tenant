<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\PrimaNota;
use App\Models\Scadenza;
use App\Models\Pagamento;
use Illuminate\View\View;

class AccountingDashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index(): View
    {
        $company = CompanySetting::active();

        $stats = [
            'regime' => $company?->regime_contabile,
            'prima_note_count' => PrimaNota::count(),
            'scadenze_open' => Scadenza::whereIn('stato', ['open', 'partial'])->count(),
            'pagamenti_month' => Pagamento::whereBetween('data_pagamento', [now()->startOfMonth(), now()->endOfMonth()])->count(),
        ];

        $latestPrimaNote = PrimaNota::query()
            ->latest('data_registrazione')
            ->limit(10)
            ->with(['receivedInvoice', 'invoice.customer'])
            ->get();

        $latestScadenze = Scadenza::query()
            ->whereIn('stato', ['open', 'partial'])
            ->orderBy('data_scadenza')
            ->limit(10)
            ->with(['receivedInvoice', 'invoice.customer'])
            ->get();

        return view('accounting.dashboard', compact('company', 'stats', 'latestPrimaNote', 'latestScadenze'));
    }
}
