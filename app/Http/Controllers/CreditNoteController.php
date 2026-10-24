<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Product;
use App\Services\CompanyService;
use App\Services\CreditNoteFatturaPaXmlGenerator;
use App\Services\FatturaXmlPreflightService;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Http\RedirectResponse;

class CreditNoteController extends Controller
{
    private CompanyService $companyService;

    public function __construct(CompanyService $companyService)
    {
        $this->middleware('auth');

        $this->companyService = $companyService;
    }

    public function index()
    {
        $perPage = request('per_page', 10);
        $search = request('search', null);
        $sort = request('sort', 'id');
        $direction = request('direction', 'asc') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['id', 'credit_note_number', 'credit_note_date', 'total', 'status', 'created_at', 'customer'];

        $query = CreditNote::query();

        if ($search) {
            $statusIt = [
                'draft' => 'Bozza',
                'issued' => 'Emessa',
            ];
            $searchNormalized = strtolower(trim((string) $search));
            $matchingStatusCodes = [];
            if ($searchNormalized !== '') {
                foreach ($statusIt as $code => $label) {
                    if (str_contains(strtolower($label), $searchNormalized)) {
                        $matchingStatusCodes[] = $code;
                    }
                }
            }

            $query->where(function ($q) use ($search, $matchingStatusCodes) {
                $q->where('credit_note_number', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->when(!empty($matchingStatusCodes), function ($qs) use ($matchingStatusCodes) {
                        $qs->orWhereIn('status', $matchingStatusCodes);
                    })
                    ->orWhereHas('customer', function ($qc) use ($search) {
                        $qc->where('company_name', 'like', "%{$search}%");
                    });
            });
        }

        if (in_array($sort, $allowedSorts, true)) {
            if ($sort === 'customer') {
                $query->leftJoin('subjects as customers', 'credit_notes.customer_id', '=', 'customers.id')
                    ->select('credit_notes.*')
                    ->orderBy('customers.company_name', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }
        }

        $creditNotes = $query->with('customer')->paginate($perPage)->appends(request()->query());

        return view('credit-notes.index', compact('creditNotes'));
    }

    public function create()
    {
        $customers = Customer::all();
        $products = Product::with(['serials:id,product_id,serial_number'])->get();

        $productCatalog = $products->map(function ($p) {
            return [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'barcode' => $p->barcode,
                'description' => $p->description,
                'selling_price' => $p->selling_price,
                'vat_rate' => $p->vat_rate,
                'serials' => $p->serials ? $p->serials->pluck('serial_number')->filter()->values()->all() : [],
            ];
        })->values()->all();

        $year = now()->year;

        $seqs = CreditNote::whereYear('credit_note_date', $year)
            ->pluck('credit_note_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos((string) $num, '-');
                return $pos !== false ? (int) substr((string) $num, $pos + 1) : 0;
            })->toArray();

        $nextCreditNoteNumber = $this->nextCreditNoteNumberForYear($year, $seqs);
        $creditNoteNumberingConfig = [
            'start_year' => config('accounting.document_numbering.start_year'),
            'quote_start' => (int) config('accounting.document_numbering.credit_note_start', 1),
        ];

        $docs = CreditNote::whereNotNull('credit_note_number')->get(['credit_note_number', 'credit_note_date']);
        $creditNoteSeqs = [];
        foreach ($docs as $d) {
            $y = $d->credit_note_date ? \Carbon\Carbon::parse($d->credit_note_date)->year : now()->year;
            $pos = strrpos((string) $d->credit_note_number, '-');
            $s = $pos !== false ? (int) substr((string) $d->credit_note_number, $pos + 1) : 0;
            $creditNoteSeqs[$y][] = $s;
        }

        $initialItemIndex = 0;

        return view('credit-notes.create', compact(
            'customers',
            'products',
            'productCatalog',
            'nextCreditNoteNumber',
            'creditNoteSeqs',
            'initialItemIndex',
            'creditNoteNumberingConfig'
        ));
    }

    public function createFromInvoice(Invoice $invoice)
    {
        $invoice->loadMissing('customer', 'items.product');

        $customers = Customer::all();
        $products = Product::with(['serials:id,product_id,serial_number'])->get();

        $productCatalog = $products->map(function ($p) {
            return [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'barcode' => $p->barcode,
                'description' => $p->description,
                'selling_price' => $p->selling_price,
                'vat_rate' => $p->vat_rate,
                'serials' => $p->serials ? $p->serials->pluck('serial_number')->filter()->values()->all() : [],
            ];
        })->values()->all();

        $year = now()->year;

        $seqs = CreditNote::whereYear('credit_note_date', $year)
            ->pluck('credit_note_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos((string) $num, '-');
                return $pos !== false ? (int) substr((string) $num, $pos + 1) : 0;
            })->toArray();

        $nextCreditNoteNumber = $this->nextCreditNoteNumberForYear($year, $seqs);
        $creditNoteNumberingConfig = [
            'start_year' => config('accounting.document_numbering.start_year'),
            'quote_start' => (int) config('accounting.document_numbering.credit_note_start', 1),
        ];

        $docs = CreditNote::whereNotNull('credit_note_number')->get(['credit_note_number', 'credit_note_date']);
        $creditNoteSeqs = [];
        foreach ($docs as $d) {
            $y = $d->credit_note_date ? \Carbon\Carbon::parse($d->credit_note_date)->year : now()->year;
            $pos = strrpos((string) $d->credit_note_number, '-');
            $s = $pos !== false ? (int) substr((string) $d->credit_note_number, $pos + 1) : 0;
            $creditNoteSeqs[$y][] = $s;
        }

        $prefillCustomerName = optional($invoice->customer)->company_name;
        $prefillItems = $invoice->items;
        $initialItemIndex = $prefillItems->count();

        $prefillTotal = (float) ($invoice->total ?? 0);
        $prefillTotalWithVat = (float) $invoice->items->sum(function ($it) {
            return ($it->subtotal ?? 0) * (1 + (($it->vat_rate ?? 22.00) / 100));
        });

        $defaultDate = now()->toDateString();
        $prefillNotes = trim('Da fattura ' . ($invoice->invoice_number ?: ('#' . $invoice->id)));

        return view('credit-notes.create', compact(
            'customers',
            'products',
            'productCatalog',
            'nextCreditNoteNumber',
            'creditNoteSeqs',
            'invoice',
            'prefillCustomerName',
            'prefillItems',
            'initialItemIndex',
            'prefillTotal',
            'prefillTotalWithVat',
            'defaultDate',
            'prefillNotes',
            'creditNoteNumberingConfig'
        ));
    }

    public function store(Request $request)
    {
        $request->validate([
            'invoice_id' => 'nullable|integer|exists:invoices,id',
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'quote_date' => 'required|date',
            'quote_number' => 'nullable|string|max:255',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
            'notes' => 'nullable|string',
            'refund_method' => 'nullable|string|max:100',
            'refund_date' => 'nullable|date',
            'refund_reference' => 'nullable|string|max:255',
            'items' => 'array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
        ]);

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        $creditNote = CreditNote::create([
            'invoice_id' => $request->filled('invoice_id') ? (int) $request->input('invoice_id') : null,
            'customer_id' => $customer->id,
            'credit_note_date' => $request->quote_date,
            'total' => $request->total,
            'status' => $request->status,
            'notes' => $request->notes,
            'refund_method' => $request->input('refund_method'),
            'refund_date' => $request->input('refund_date') ?: null,
            'refund_reference' => $request->input('refund_reference'),
        ]);

        if ($request->filled('quote_number')) {
            $creditNote->credit_note_number = $request->quote_number;
            $creditNote->saveQuietly();
        }

        if ($request->has('items')) {
            foreach ($request->items as $itemData) {
                $product = Product::findOrFail((int) $itemData['product_id']);
                $resolvedName = (string) ($product->name ?? '');
                $itemData['nameproduct'] = function_exists('mb_substr')
                    ? mb_substr($resolvedName, 0, 100)
                    : substr($resolvedName, 0, 100);
                $itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
                $itemData['description'] = $itemData['description'] ?? $product->description ?? null;
                $itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
                $itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;

                $creditNote->items()->create($itemData);
            }
        }

        return redirect()->route('credit-notes.index')->with('success', 'Nota di credito creata con successo.');
    }

    public function show(string $id)
    {
        $creditNote = CreditNote::with('customer', 'invoice', 'items.product')->findOrFail($id);
        return view('credit-notes.show', compact('creditNote'));
    }

    public function generateXml(CreditNote $credit_note)
    {
        $creditNote = $credit_note->loadMissing('customer', 'invoice', 'items.product');

        // Company data MUST come from CompanySetting (no env fallbacks)
        $company = \App\Models\CompanySetting::active() ?? \App\Models\CompanySetting::first();
        if (!$company) {
            $companyEditUrl = route('company.edit');
            $message = '<div class="fw-bold mb-1">Impossibile generare l\'XML: configurazione Azienda mancante.</div>'
                . '<div class="mb-2">Per procedere devi prima inserire i dati aziendali.</div>'
                . '<div>Vai su <a href="' . htmlspecialchars($companyEditUrl, ENT_QUOTES, 'UTF-8') . '">Azienda → Modifica</a>.</div>';
            return redirect()->back()->with('error_html', $message);
        }

        $validationErrors = $this->validateCreditNoteData($creditNote);
        if (!empty($validationErrors)) {
            return redirect()->back()->with('error_html', $this->buildXmlValidationErrorHtml(
                $validationErrors,
                'Impossibile generare l\'XML della nota di credito: dati mancanti o non validi.'
            ))->withInput();
        }

        try {
            $generator = new CreditNoteFatturaPaXmlGenerator($creditNote);
            $payload = $generator->generate();
            $xmlString = $payload['xml'];
            $filename = 'nota_credito_' . ($creditNote->credit_note_number ?: $creditNote->id) . '.xml';

            return response($xmlString, 200, [
                'Content-Type' => 'application/xml',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Errore generazione XML: ' . $e->getMessage());
        }
    }

    /**
     * Validate credit note and related data before XML generation.
     * Returns an array of error messages (empty if ok).
     */
    private function validateCreditNoteData(CreditNote $creditNote): array
    {
        return app(FatturaXmlPreflightService::class)->validateCreditNote($creditNote);
    }

    private function buildXmlValidationErrorHtml(array $errors, string $title): string
    {
        $items = '';
        foreach (array_unique($errors) as $error) {
            $items .= '<li>' . htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') . '</li>';
        }

        return '<div class="fw-bold mb-1">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div class="mb-2">Controlla questi campi prima di riprovare:</div>'
            . '<ul class="mb-0">' . $items . '</ul>';
    }

    public function edit(string $id)
    {
        $creditNote = CreditNote::with('customer', 'invoice', 'items.product')->findOrFail($id);
        $customers = Customer::all();
        $products = Product::with(['serials:id,product_id,serial_number'])->get();

        $productCatalog = $products->map(function ($p) {
            return [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'barcode' => $p->barcode,
                'description' => $p->description,
                'selling_price' => $p->selling_price,
                'vat_rate' => $p->vat_rate,
                'serials' => $p->serials ? $p->serials->pluck('serial_number')->filter()->values()->all() : [],
            ];
        })->values()->all();

        $docYear = $creditNote->credit_note_date ? \Carbon\Carbon::parse($creditNote->credit_note_date)->year : now()->year;

        $seqs = CreditNote::whereYear('credit_note_date', $docYear)
            ->where('id', '!=', $creditNote->id)
            ->pluck('credit_note_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos((string) $num, '-');
                return $pos !== false ? (int) substr((string) $num, $pos + 1) : 0;
            })->toArray();

        $nextCreditNoteNumber = $this->nextCreditNoteNumberForYear($docYear, $seqs);
        $creditNoteNumberingConfig = [
            'start_year' => config('accounting.document_numbering.start_year'),
            'quote_start' => (int) config('accounting.document_numbering.credit_note_start', 1),
        ];

        $docs = CreditNote::whereNotNull('credit_note_number')->get(['credit_note_number', 'credit_note_date']);
        $creditNoteSeqs = [];
        foreach ($docs as $d) {
            $y = $d->credit_note_date ? \Carbon\Carbon::parse($d->credit_note_date)->year : now()->year;
            $pos = strrpos((string) $d->credit_note_number, '-');
            $s = $pos !== false ? (int) substr((string) $d->credit_note_number, $pos + 1) : 0;
            if ($d->id != $creditNote->id) {
                $creditNoteSeqs[$y][] = $s;
            }
        }

        return view('credit-notes.edit', compact(
            'creditNote',
            'customers',
            'products',
            'productCatalog',
            'nextCreditNoteNumber',
            'creditNoteSeqs',
            'creditNoteNumberingConfig'
        ));
    }

    public function update(Request $request, string $id)
    {
        $request->validate([
            'invoice_id' => 'nullable|integer|exists:invoices,id',
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'quote_date' => 'required|date',
            'quote_number' => 'nullable|string|max:255',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
            'notes' => 'nullable|string',
            'refund_method' => 'nullable|string|max:100',
            'refund_date' => 'nullable|date',
            'refund_reference' => 'nullable|string|max:255',
            'items' => 'array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
        ]);

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        $creditNote = CreditNote::findOrFail($id);

        $creditNote->update([
            'invoice_id' => $request->filled('invoice_id') ? (int) $request->input('invoice_id') : null,
            'customer_id' => $customer->id,
            'credit_note_date' => $request->quote_date,
            'total' => $request->total,
            'status' => $request->status,
            'notes' => $request->notes,
            'refund_method' => $request->input('refund_method'),
            'refund_date' => $request->input('refund_date') ?: null,
            'refund_reference' => $request->input('refund_reference'),
        ]);

        if ($request->filled('quote_number')) {
            $creditNote->credit_note_number = $request->quote_number;
            $creditNote->saveQuietly();
        }

        $creditNote->items()->delete();

        if ($request->has('items')) {
            foreach ($request->items as $itemData) {
                $product = Product::findOrFail((int) $itemData['product_id']);
                $resolvedName = (string) ($product->name ?? '');
                $itemData['nameproduct'] = function_exists('mb_substr')
                    ? mb_substr($resolvedName, 0, 100)
                    : substr($resolvedName, 0, 100);
                $itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
                $itemData['description'] = $itemData['description'] ?? $product->description ?? null;
                $itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
                $itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;

                $creditNote->items()->create($itemData);
            }
        }

        return redirect()->route('credit-notes.index')->with('success', 'Nota di credito aggiornata con successo.');
    }

    public function destroy(string $id)
    {
        $creditNote = CreditNote::findOrFail($id);
        $creditNote->delete();

        return redirect()->route('credit-notes.index')->with('success', 'Nota di credito eliminata con successo.');
    }

    public function pdf(CreditNote $credit_note)
    {
        $creditNote = CreditNote::with('customer.paymentMethod', 'customer.addresses', 'invoice.customer.paymentMethod', 'invoice.paymentMethod', 'items.product.nature')->findOrFail($credit_note->id);

        $companyData = $this->companyService->getCompanyDataForPdf();

        $pdf = PDF::loadView('credit-notes.pdf', compact('creditNote', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait');

        $filename = 'credit_note_' . ($creditNote->credit_note_number ?: $creditNote->id) . '.pdf';
        return $pdf->stream($filename);
    }

    private function creditNoteBaseSequenceForYear(int $year): int
    {
        $startYear = config('accounting.document_numbering.start_year');
        $isConfiguredYear = is_numeric($startYear) && (int) $startYear === $year;

        if (!$isConfiguredYear) {
            return 1;
        }

        return max(1, (int) config('accounting.document_numbering.credit_note_start', 1));
    }

    private function nextCreditNoteNumberForYear(int $year, array $seqs): string
    {
        $seq = $this->creditNoteBaseSequenceForYear($year);

        while (in_array($seq, $seqs, true)) {
            $seq++;
        }

        return sprintf('NC%d-%06d', $year, $seq);
    }
}
