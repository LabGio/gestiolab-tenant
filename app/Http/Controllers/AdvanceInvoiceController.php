<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Pagamento;
use App\Services\InvoiceScadenzaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdvanceInvoiceController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function registerPayment(Request $request, Invoice $invoice): RedirectResponse
    {
        if (!$invoice->isAdvance()) {
            return redirect()->back()->withErrors([
                'payment_amount' => 'I pagamenti parziali sono consentiti solo su fatture d\'acconto.',
            ]);
        }

        $data = $request->validate([
            'payment_amount' => 'required|numeric|min:0.01',
            'payment_date' => 'nullable|date',
            'payment_method' => 'nullable|string|max:100',
            'payment_reference' => 'nullable|string|max:255',
            'payment_note' => 'nullable|string|max:1000',
        ]);

        $residualBefore = $invoice->getResidualAmount();
        $amount = (float) $data['payment_amount'];

        if ($amount > $residualBefore) {
            return redirect()->back()->withErrors([
                'payment_amount' => 'L\'importo pagamento supera il residuo dell\'acconto.',
            ]);
        }

        Pagamento::create([
            'invoice_id' => $invoice->id,
            'data_pagamento' => $data['payment_date'] ?? now()->toDateString(),
            'importo' => $amount,
            'metodo' => $data['payment_method'] ?? null,
            'riferimento' => $data['payment_reference'] ?? null,
            'note' => $data['payment_note'] ?? null,
            'meta' => ['source' => 'advance_invoice'],
        ]);

        (new InvoiceScadenzaService())->syncForInvoice($invoice->fresh(['paymentMethod', 'payments', 'advanceRelations']));

        $invoice->refresh();
        $residualAfter = $invoice->getResidualAmount();

        if ($residualAfter <= 0) {
            $invoice->status = 'paid';
        } elseif ($residualAfter < (float) ($invoice->advance_amount ?? $invoice->total ?? 0)) {
            $invoice->status = 'partially_paid';
        }
        $invoice->save();

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Pagamento registrato correttamente.');
    }
}
