<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\Invoice;
use App\Models\Pagamento;
use App\Models\PianoDeiConti;
use App\Services\InvoiceScadenzaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
        $invoice->assertDocumentIssued();

        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $data = $request->validate([
            'payment_amount' => 'required|numeric|min:0.01',
            'payment_date' => 'nullable|date',
            'payment_method' => ['required', Rule::in(['bonifico', 'contanti', 'carta', 'assegno', 'sdd_rid', 'altro'])],
            'strumento_conto_id' => [
                'required',
                'integer',
                Rule::exists('conti', 'id')->where(fn ($query) => $query
                    ->where('piano_dei_conti_id', $piano->id)
                    ->where('is_active', true)
                    ->where('is_postable', true)),
            ],
            'payment_reference' => 'nullable|string|max:255',
            'payment_note' => 'nullable|string|max:1000',
        ]);

        $strumento = Conto::query()->findOrFail((int) $data['strumento_conto_id']);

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
            'strumento' => $strumento->code . ' — ' . $strumento->name,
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
