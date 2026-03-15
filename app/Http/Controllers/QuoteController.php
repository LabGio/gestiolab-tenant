<?php

namespace App\Http\Controllers;

use App\Mail\QuotePdfMail;
use App\Models\Quote;
use App\Models\Customer;
use App\Models\Product;
use App\Services\CompanyService;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use App\Services\ConvertQuoteToOrder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class QuoteController extends Controller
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

        $allowedSorts = ['id', 'quote_number', 'quote_date', 'total', 'status', 'created_at', 'customer'];

        $query = Quote::query();

        if ($search) {
            $statusIt = [
                'draft' => 'Bozza',
                'sent' => 'Inviato',
                'accepted' => 'Accettato',
                'rejected' => 'Rifiutato',
                'converted' => 'Convertito',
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
                $q->where('quote_number', 'like', "%{$search}%")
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
                $query->leftJoin('subjects as customers', 'quotes.customer_id', '=', 'customers.id')
                      ->select('quotes.*')
                      ->orderBy('customers.company_name', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }
        }

        $quotes = $query->with('customer')->paginate($perPage)->appends(request()->query());

        return view('quotes.index', compact('quotes'));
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

        $seqs = Quote::whereYear('quote_date', $year)
            ->pluck('quote_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos($num, '-');
                return $pos !== false ? (int) substr($num, $pos + 1) : 0;
            })->toArray();

        $nextQuoteNumber = $this->nextQuoteNumberForYear($year, $seqs);

        $quoteNumberingConfig = [
            'start_year' => config('accounting.document_numbering.start_year'),
            'quote_start' => (int) config('accounting.document_numbering.quote_start', 1),
        ];

        $quotes = Quote::whereNotNull('quote_number')->get(['quote_number', 'quote_date']);
        $quoteSeqs = [];
        foreach ($quotes as $q) {
            $y = $q->quote_date ? \Carbon\Carbon::parse($q->quote_date)->year : now()->year;
            $pos = strrpos($q->quote_number, '-');
            $s = $pos !== false ? (int) substr($q->quote_number, $pos + 1) : 0;
            $quoteSeqs[$y][] = $s;
        }

        return view('quotes.create', compact('customers', 'products', 'productCatalog', 'nextQuoteNumber', 'quoteSeqs', 'quoteNumberingConfig'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'quote_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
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

        $quote = Quote::create([
            'customer_id' => $customer->id,
            'quote_date' => $request->quote_date,
            'total' => $request->total,
            'status' => $request->status,
        ]);

        if ($request->filled('quote_number')) {
            $quote->quote_number = $request->quote_number;
            $quote->saveQuietly();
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
                $quote->items()->create($itemData);
            }
        }

        return redirect()->route('quotes.index')->with('success', 'Preventivo creato con successo.');
    }

    public function show(string $id)
    {
        $quote = Quote::with('customer', 'items.product')->findOrFail($id);
        return view('quotes.show', compact('quote'));
    }

    public function edit(string $id)
    {
        $quote = Quote::with('customer', 'items.product')->findOrFail($id);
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

        $quoteYear = $quote->quote_date ? \Carbon\Carbon::parse($quote->quote_date)->year : now()->year;

        $seqs = Quote::whereYear('quote_date', $quoteYear)
            ->where('id', '!=', $quote->id)
            ->pluck('quote_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos($num, '-');
                return $pos !== false ? (int) substr($num, $pos + 1) : 0;
            })->toArray();

        $year = $quoteYear;
        $nextQuoteNumber = $this->nextQuoteNumberForYear($year, $seqs);

        $quoteNumberingConfig = [
            'start_year' => config('accounting.document_numbering.start_year'),
            'quote_start' => (int) config('accounting.document_numbering.quote_start', 1),
        ];

        $quotes = Quote::whereNotNull('quote_number')->get(['quote_number', 'quote_date']);
        $quoteSeqs = [];
        foreach ($quotes as $q) {
            $y = $q->quote_date ? \Carbon\Carbon::parse($q->quote_date)->year : now()->year;
            $pos = strrpos($q->quote_number, '-');
            $s = $pos !== false ? (int) substr($q->quote_number, $pos + 1) : 0;
            if ($q->id != $quote->id) {
                $quoteSeqs[$y][] = $s;
            }
        }

        return view('quotes.edit', compact('quote', 'customers', 'products', 'productCatalog', 'nextQuoteNumber', 'quoteSeqs', 'quoteNumberingConfig'));
    }

    public function update(Request $request, string $id)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'quote_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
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

        $quote = Quote::findOrFail($id);
        $originalStatus = $quote->status;

        $quote->update([
            'customer_id' => $customer->id,
            'quote_date' => $request->quote_date,
            'total' => $request->total,
            'status' => $request->status,
        ]);

        if ($request->filled('quote_number')) {
            $quote->quote_number = $request->quote_number;
            $quote->saveQuietly();
        }

        $quote->items()->delete();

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
                $quote->items()->create($itemData);
            }
        }

        // Se lo status è cambiato in "accepted" proviamo a convertire il preventivo in ordine
        $message = 'Preventivo aggiornato con successo.';
        if ($originalStatus !== 'accepted' && $quote->status === 'accepted') {
            try {
                $order = app(ConvertQuoteToOrder::class)->execute($quote);
                $message = 'Preventivo aggiornato e ordine creato con successo.';
                return redirect()->route('orders.show', $order)->with('success', $message);
            } catch (ValidationException $e) {
                Log::warning('Conversione preventivo->ordine non eseguita: ' . $e->getMessage());
                $errors = Arr::flatten($e->errors());
                $message = 'Preventivo aggiornato, ma non è stato possibile creare l\'ordine: ' . implode(' ', $errors);
            } catch (\Throwable $e) {
                Log::error('Errore durante conversione preventivo->ordine: ' . $e->getMessage());
                $message = 'Preventivo aggiornato, ma si è verificato un errore durante la creazione dell\'ordine.';
            }
        }

        return redirect()->route('quotes.index')->with('success', $message);
    }

    public function destroy(string $id)
    {
        $quote = Quote::findOrFail($id);
        $quote->delete();

        return redirect()->route('quotes.index')->with('success', 'Preventivo eliminato con successo.');
    }

    public function pdf(string $id)
    {
        $quote = Quote::with('customer', 'items.product')->findOrFail($id);

        $companyData = $this->companyService->getCompanyDataForPdf();

        $pdf = PDF::loadView('quotes.pdf', compact('quote', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait');

        $filename = 'preventivo_' . ($quote->quote_number ?: $quote->id) . '.pdf';
        return $pdf->stream($filename);
    }

    public function sendPdfEmail(string $id)
    {
        $quote = Quote::with('customer', 'items.product')->findOrFail($id);

        $email = trim((string) ($quote->customer?->email ?? ''));
        if ($email === '') {
            return redirect()->back()->with('error', 'Impossibile inviare: il cliente non ha un indirizzo email.');
        }

        $companyData = $this->companyService->getCompanyDataForPdf();

        $pdf = PDF::loadView('quotes.pdf', compact('quote', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait');

        $filename = 'preventivo_' . ($quote->quote_number ?: $quote->id) . '.pdf';

        try {
            $pdfContent = $pdf->output();

            Mail::to($email)->send(new QuotePdfMail(
                quote: $quote,
                pdfContent: $pdfContent,
                filename: $filename,
            ));

            if (config('audit.enabled', true)) {
                $user = Auth::user();
                $actor = $user ? [
                    'type' => class_basename($user),
                    'id' => $user->id,
                    'email' => $user->email ?? null,
                ] : [
                    'type' => 'guest',
                ];

                $request = request();
                $reqContext = $request ? [
                    'ip' => $request->ip(),
                    'method' => $request->method(),
                    'url' => $request->fullUrl(),
                    'user_agent' => $request->userAgent(),
                    'request_id' => $request->headers->get('X-Request-Id'),
                ] : [
                    'type' => 'none',
                ];

                Log::channel(config('audit.channel', 'audit'))->info('Quote PDF email sent', [
                    'actor' => $actor,
                    'model' => [
                        'type' => Quote::class,
                        'id' => (string) $quote->id,
                    ],
                    'request' => $reqContext,
                    'data' => [
                        'quote_number' => $quote->quote_number,
                        'quote_display_number' => $quote->quote_number ?: (string) $quote->id,
                        'customer_id' => $quote->customer_id,
                        'customer_name' => $quote->customer?->company_name,
                        'customer_email' => $quote->customer?->email,
                        'to' => $email,
                        'filename' => $filename,
                    ],
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Impossibile inviare preventivo via email', [
                'quote_id' => $quote->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error', 'Invio email non riuscito. Controlla la configurazione mail e riprova.');
        }

        return redirect()->back()->with('success', 'Preventivo inviato via email a ' . $email . '.');
    }

    private function quoteBaseSequenceForYear(int $year): int
    {
        $startYear = config('accounting.document_numbering.start_year');
        $isConfiguredYear = is_numeric($startYear) && (int) $startYear === $year;

        if (!$isConfiguredYear) {
            return 1;
        }

        return max(1, (int) config('accounting.document_numbering.quote_start', 1));
    }

    private function nextQuoteNumberForYear(int $year, array $seqs): string
    {
        $seq = $this->quoteBaseSequenceForYear($year);

        while (in_array($seq, $seqs, true)) {
            $seq++;
        }

        return sprintf('QUO%d-%06d', $year, $seq);
    }
}
