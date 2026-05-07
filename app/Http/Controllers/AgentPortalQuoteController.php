<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Quote;
use App\Models\SalesCase;
use App\Services\QuoteWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AgentPortalQuoteController extends Controller
{
    public function __construct(private readonly QuoteWorkflowService $quoteWorkflowService)
    {
        $this->middleware('auth:agent');
    }

    public function create(SalesCase $salesCase)
    {
        $agent = $this->currentAgent();
        $this->assertCanManageSalesCase($salesCase, $agent);

        if ($salesCase->quote) {
            return redirect()->route('sa.sales-cases.quotes.edit', [$salesCase, $salesCase->quote]);
        }

        $quote = new Quote([
            'customer_id' => $salesCase->customer_id,
            'quote_date' => now()->toDateString(),
            'status' => 'draft',
        ]);
        $quote->setRelation('customer', $salesCase->customer);

        return view('quotes.create', array_merge(
            $this->quoteWorkflowService->formData(null, $salesCase->customer_id),
            $this->viewContext($salesCase, $quote, route('sa.sales-cases.quotes.store', $salesCase), 'POST', 'Crea preventivo')
        ));
    }

    public function store(Request $request, SalesCase $salesCase): RedirectResponse
    {
        $agent = $this->currentAgent();
        $this->assertCanManageSalesCase($salesCase, $agent);

        $data = $request->validate($this->quoteWorkflowService->rules());
        $data['customer_name'] = (string) $salesCase->customer?->company_name;

        $result = $this->quoteWorkflowService->save($data, null, [
            'sales_case_id' => $salesCase->id,
        ]);

        return redirect()->route('sa.sales-cases.show', $salesCase)->with('success', $result['message']);
    }

    public function edit(SalesCase $salesCase, Quote $quote)
    {
        $agent = $this->currentAgent();
        $this->assertCanManageQuote($salesCase, $quote, $agent);

        $quote->loadMissing('customer', 'items.product');

        return view('quotes.edit', array_merge(
            $this->quoteWorkflowService->formData($quote, $salesCase->customer_id),
            $this->viewContext($salesCase, $quote, route('sa.sales-cases.quotes.update', [$salesCase, $quote]), 'PATCH', 'Salva nuova versione')
        ));
    }

    public function update(Request $request, SalesCase $salesCase, Quote $quote): RedirectResponse
    {
        $agent = $this->currentAgent();
        $this->assertCanManageQuote($salesCase, $quote, $agent);

        $data = $request->validate($this->quoteWorkflowService->rules());
        $data['customer_name'] = (string) $salesCase->customer?->company_name;

        $result = $this->quoteWorkflowService->save($data, $quote, [
            'sales_case_id' => $salesCase->id,
        ]);

        return redirect()->route('sa.sales-cases.show', $salesCase)->with('success', $result['message']);
    }

    public function pdf(SalesCase $salesCase, Quote $quote)
    {
        $agent = $this->currentAgent();
        $this->assertCanManageQuote($salesCase, $quote, $agent);

        $filename = 'preventivo_' . ($quote->quote_number ?: $quote->id) . '.pdf';

        return $this->quoteWorkflowService->buildPdf($quote)->stream($filename);
    }

    public function sendPdfEmail(SalesCase $salesCase, Quote $quote): RedirectResponse
    {
        $agent = $this->currentAgent();
        $this->assertCanManageQuote($salesCase, $quote, $agent);

        try {
            $email = $this->quoteWorkflowService->sendPdfEmail($quote, $agent);
        } catch (ValidationException $e) {
            $errors = collect($e->errors())->flatten()->implode(' ');

            return back()->with('error', $errors);
        }

        return back()->with('success', 'Preventivo inviato via email a ' . $email . '.');
    }

    private function currentAgent(): Agent
    {
        /** @var Agent $agent */
        $agent = Auth::guard('agent')->user();

        return $agent;
    }

    private function assertCanManageSalesCase(SalesCase $salesCase, Agent $agent): void
    {
        abort_unless((int) $salesCase->agent_id === (int) $agent->id, 403);
        abort_if(
            in_array($salesCase->status, [SalesCase::STATUS_PENDING, SalesCase::STATUS_REJECTED_BY_AGENT], true),
            403,
            'La pratica deve essere accettata prima di poter gestire il preventivo.'
        );
    }

    private function assertCanManageQuote(SalesCase $salesCase, Quote $quote, Agent $agent): void
    {
        $this->assertCanManageSalesCase($salesCase, $agent);
        abort_unless((int) $quote->sales_case_id === (int) $salesCase->id, 404);
    }

    /**
     * @return array<string,mixed>
     */
    private function viewContext(SalesCase $salesCase, Quote $quote, string $formAction, string $formMethod, string $submitLabel): array
    {
        return [
            'quote' => $quote,
            'salesCase' => $salesCase,
            'customerLocked' => true,
            'layoutView' => 'sa.layouts.app',
            'pageTitle' => $quote->exists ? 'Nuova versione preventivo pratica' : 'Nuovo preventivo pratica',
            'formAction' => $formAction,
            'formMethod' => $formMethod,
            'cancelUrl' => route('sa.sales-cases.show', $salesCase),
            'submitLabel' => $submitLabel,
            'allowProductCreation' => false,
        ];
    }
}
