<?php

namespace App\Services;

use App\Mail\QuotePdfMail;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\SalesCase;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class QuoteWorkflowService
{
    public function __construct(
        private readonly CompanyService $companyService,
        private readonly ConvertQuoteToOrder $convertQuoteToOrder,
    ) {
    }

    public function rules(): array
    {
        return [
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'quote_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
            'quote_number' => 'nullable|string|max:255',
            'items' => 'array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
        ];
    }

    public function formData(?Quote $quote = null, ?int $fixedCustomerId = null): array
    {
        $customers = $fixedCustomerId
            ? Customer::query()->whereKey($fixedCustomerId)->get()
            : Customer::all();

        $products = Product::with(['serials:id,product_id,serial_number'])->get();

        $productCatalog = $products->map(function ($product) {
            return [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'barcode' => $product->barcode,
                'description' => $product->description,
                'selling_price' => $product->selling_price,
                'vat_rate' => $product->vat_rate,
                'serials' => $product->serials ? $product->serials->pluck('serial_number')->filter()->values()->all() : [],
            ];
        })->values()->all();

        $year = $quote?->quote_date ? Carbon::parse($quote->quote_date)->year : now()->year;

        $seqs = Quote::whereYear('quote_date', $year)
            ->when($quote, fn ($query) => $query->where('id', '!=', $quote->id))
            ->pluck('quote_number')
            ->filter()
            ->map(function ($number) {
                $pos = strrpos($number, '-');

                return $pos !== false ? (int) substr($number, $pos + 1) : 0;
            })->toArray();

        $nextQuoteNumber = $this->nextQuoteNumberForYear($year, $seqs);

        $quoteNumberingConfig = [
            'start_year' => config('accounting.document_numbering.start_year'),
            'quote_start' => (int) config('accounting.document_numbering.quote_start', 1),
        ];

        $quotes = Quote::whereNotNull('quote_number')->get(['id', 'quote_number', 'quote_date']);
        $quoteSeqs = [];
        foreach ($quotes as $existingQuote) {
            $quoteYear = $existingQuote->quote_date ? Carbon::parse($existingQuote->quote_date)->year : now()->year;
            $pos = strrpos($existingQuote->quote_number, '-');
            $seq = $pos !== false ? (int) substr($existingQuote->quote_number, $pos + 1) : 0;
            if (!$quote || $existingQuote->id !== $quote->id) {
                $quoteSeqs[$quoteYear][] = $seq;
            }
        }

        return compact('customers', 'products', 'productCatalog', 'nextQuoteNumber', 'quoteSeqs', 'quoteNumberingConfig');
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $extraAttributes
     * @return array{quote: Quote, order: mixed, message: string}
     */
    public function save(array $data, ?Quote $quote = null, array $extraAttributes = []): array
    {
        $customer = Customer::where('company_name', $data['customer_name'])->firstOrFail();
        $salesCaseId = (int) ($extraAttributes['sales_case_id'] ?? $quote?->sales_case_id ?? 0);

        if ($salesCaseId > 0) {
            return $this->saveSalesCaseQuoteVersion($data, $customer, $quote, $extraAttributes, $salesCaseId);
        }

        $isUpdate = $quote !== null;

        $attributes = array_merge([
            'customer_id' => $customer->id,
            'quote_date' => $data['quote_date'],
            'total' => $data['total'],
            'status' => $data['status'],
        ], $extraAttributes);

        if ($quote) {
            $quote->update($attributes);
        } else {
            $quote = Quote::create($attributes);
        }

        if (!empty($data['quote_number'])) {
            $quote->quote_number = $data['quote_number'];
            $quote->saveQuietly();
        }

        $this->syncQuoteItems($quote, $data['items'] ?? [], true);

        $order = null;
        $message = $isUpdate ? 'Preventivo aggiornato con successo.' : 'Preventivo creato con successo.';

        $quote->loadMissing('items.product');

        if ($quote->status === 'accepted' && !$quote->order()->exists()) {
            try {
                $order = $this->convertQuoteToOrder->execute($quote);
                $message = $isUpdate
                    ? 'Preventivo aggiornato e ordine creato con successo.'
                    : 'Preventivo creato e ordine generato con successo.';
            } catch (ValidationException $e) {
                Log::warning('Conversione preventivo->ordine non eseguita', [
                    'quote_id' => $quote->id,
                    'errors' => $e->errors(),
                ]);
                $errors = Arr::flatten($e->errors());
                $message = ($isUpdate ? 'Preventivo aggiornato' : 'Preventivo creato')
                    . ', ma non e stato possibile creare l\'ordine: ' . implode(' ', $errors);
            } catch (\Throwable $e) {
                Log::error('Errore durante conversione preventivo->ordine', [
                    'quote_id' => $quote->id,
                    'error' => $e->getMessage(),
                ]);
                $message = ($isUpdate ? 'Preventivo aggiornato' : 'Preventivo creato')
                    . ', ma si e verificato un errore durante la creazione dell\'ordine.';
            }
        }

        $quote->refresh()->loadMissing('salesCase', 'order');
        $this->syncSalesCase($quote);

        return [
            'quote' => $quote,
            'order' => $order,
            'message' => $message,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $extraAttributes
     * @return array{quote: Quote, order: mixed, message: string}
     */
    private function saveSalesCaseQuoteVersion(array $data, Customer $customer, ?Quote $quote, array $extraAttributes, int $salesCaseId): array
    {
        return DB::transaction(function () use ($data, $customer, $quote, $extraAttributes, $salesCaseId) {
            $isUpdate = $quote !== null;

            $attributes = array_merge([
                'customer_id' => $customer->id,
                'sales_case_id' => $salesCaseId,
                'version_number' => $this->nextSalesCaseQuoteVersionNumber($salesCaseId),
                'parent_quote_id' => $quote?->id,
                'quote_date' => $data['quote_date'],
                'total' => $data['total'],
                'status' => $data['status'],
            ], $extraAttributes);

            unset($attributes['quote_number']);

            $newQuote = Quote::create($attributes);

            if (!$isUpdate && !empty($data['quote_number'])) {
                $newQuote->quote_number = $data['quote_number'];
                $newQuote->saveQuietly();
            }

            $this->syncQuoteItems($newQuote, $data['items'] ?? []);

            $order = null;
            $message = $isUpdate
                ? 'Nuova versione del preventivo creata con successo.'
                : 'Preventivo creato con successo.';

            $newQuote->loadMissing('items.product');

            if ($newQuote->status === 'accepted'
                && !$newQuote->order()->exists()
                && !$this->salesCaseQuoteOrderExists($salesCaseId)) {
                try {
                    $order = $this->convertQuoteToOrder->execute($newQuote);
                    $message = $isUpdate
                        ? 'Nuova versione del preventivo creata e ordine generato con successo.'
                        : 'Preventivo creato e ordine generato con successo.';
                } catch (ValidationException $e) {
                    Log::warning('Conversione preventivo->ordine non eseguita', [
                        'quote_id' => $newQuote->id,
                        'errors' => $e->errors(),
                    ]);
                    $errors = Arr::flatten($e->errors());
                    $message = ($isUpdate ? 'Nuova versione del preventivo creata' : 'Preventivo creato')
                        . ', ma non e stato possibile creare l\'ordine: ' . implode(' ', $errors);
                } catch (\Throwable $e) {
                    Log::error('Errore durante conversione preventivo->ordine', [
                        'quote_id' => $newQuote->id,
                        'error' => $e->getMessage(),
                    ]);
                    $message = ($isUpdate ? 'Nuova versione del preventivo creata' : 'Preventivo creato')
                        . ', ma si e verificato un errore durante la creazione dell\'ordine.';
                }
            }

            $newQuote->refresh()->loadMissing('salesCase', 'order');
            $this->syncSalesCase($newQuote);

            return [
                'quote' => $newQuote,
                'order' => $order,
                'message' => $message,
            ];
        });
    }

    public function buildPdf(Quote $quote): mixed
    {
        $quote = Quote::query()->with('customer', 'items.product')->findOrFail($quote->getKey());
        $companyData = $this->companyService->getCompanyDataForPdf();

        return PDF::loadView('quotes.pdf', compact('quote', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait');
    }

    public function sendPdfEmail(Quote $quote, ?Model $actor = null): string
    {
        $quote = Quote::query()->with('customer', 'items.product')->findOrFail($quote->getKey());

        $email = trim((string) ($quote->customer?->email ?? ''));
        if ($email === '') {
            throw ValidationException::withMessages([
                'email' => 'Impossibile inviare: il cliente non ha un indirizzo email.',
            ]);
        }

        $filename = 'preventivo_' . ($quote->quote_number ?: $quote->id) . '.pdf';

        try {
            $pdfContent = $this->buildPdf($quote)->output();

            Mail::to($email)->send(new QuotePdfMail(
                quote: $quote,
                pdfContent: $pdfContent,
                filename: $filename,
            ));

            if (config('audit.enabled', true)) {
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
                    'actor' => $actor ? [
                        'type' => class_basename($actor),
                        'id' => $actor->getKey(),
                        'email' => $actor->email ?? null,
                    ] : [
                        'type' => 'guest',
                    ],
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
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Impossibile inviare preventivo via email', [
                'quote_id' => $quote->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'email' => 'Invio email non riuscito. Controlla la configurazione mail e riprova.',
            ]);
        }

        return $email;
    }

    private function syncSalesCase(Quote $quote): void
    {
        $salesCase = $quote->salesCase;
        if (!$salesCase) {
            return;
        }

        $updates = [];
        $hasOrder = (bool) $quote->order;

        if ((int) $salesCase->current_quote_id !== (int) $quote->id) {
            $updates['current_quote_id'] = $quote->id;
        }

        if ($hasOrder || $quote->status === 'converted') {
            $updates = [
                'current_quote_id' => $quote->id,
                'status' => SalesCase::STATUS_WON,
                'closed_at' => now(),
                'last_outcome_at' => now(),
                'accepted_at' => $salesCase->accepted_at ?: now(),
            ];
        } elseif ($quote->status === 'rejected') {
            $updates = [
                'current_quote_id' => $quote->id,
                'status' => SalesCase::STATUS_LOST,
                'closed_at' => now(),
                'last_outcome_at' => now(),
                'accepted_at' => $salesCase->accepted_at ?: now(),
            ];
        } elseif (in_array($quote->status, ['draft', 'sent', 'accepted'], true) && !$salesCase->isClosed()) {
            $updates = [
                'current_quote_id' => $quote->id,
                'status' => SalesCase::STATUS_IN_PROGRESS,
                'closed_at' => null,
                'accepted_at' => $salesCase->accepted_at ?: now(),
            ];
        }

        if ($updates !== []) {
            $salesCase->update($updates);
        }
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

    /**
     * @param array<int,array<string,mixed>> $items
     */
    private function syncQuoteItems(Quote $quote, array $items, bool $replaceExisting = false): void
    {
        if ($replaceExisting) {
            $quote->items()->delete();
        }

        foreach ($items as $itemData) {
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

    private function nextSalesCaseQuoteVersionNumber(int $salesCaseId): int
    {
        $currentMaxVersion = (int) Quote::query()
            ->where('sales_case_id', $salesCaseId)
            ->lockForUpdate()
            ->max('version_number');

        return max(1, $currentMaxVersion + 1);
    }

    private function salesCaseQuoteOrderExists(int $salesCaseId): bool
    {
        return Quote::query()
            ->where('sales_case_id', $salesCaseId)
            ->whereHas('order')
            ->exists();
    }
}
