<?php

namespace App\Http\Controllers;

use App\Mail\InvoicePdfMail;
use App\Http\Requests\InvoiceRequest;
use App\Models\Invoice;
use App\Models\Customer;
use App\Models\Address;
use App\Models\Nature;
use App\Models\Product;
use App\Services\CompanyService;
use App\Services\CreateDdtFromInvoice;
use App\Services\CreateInvoiceFromDdts;
use App\Services\FatturaXmlGenerator;
use App\Services\ProductSerialInvoiceLinker;
use App\Models\Ddt;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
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
		$fatturapaFilter = request('fatturapa', null);
		$sort = request('sort', 'id');
		$direction = request('direction', 'asc') === 'desc' ? 'desc' : 'asc';

		$query = Invoice::query();

		if ($fatturapaFilter) {
			if ($fatturapaFilter === 'to_send') {
				$query->whereNull('fatturapa_key');
			} elseif ($fatturapaFilter === 'sent_any') {
				$query->whereNotNull('fatturapa_key');
			} elseif ($fatturapaFilter === 'pending_notifications') {
				$query->whereHas('fatturapaNotifications', function ($q) {
					$q->where('status', 'pending');
				});
			} elseif ($fatturapaFilter === 'receipt_available') {
				$query->whereNotNull('fatturapa_key')
					->whereNotNull('fatturapa_receipt_path');
			} elseif ($fatturapaFilter === 'error') {
				$query->where(function ($q) {
					$q->where('fatturapa_status', 'error')
					  ->orWhereNotNull('fatturapa_error_message');
				});
			} elseif (in_array($fatturapaFilter, ['sent', 'accepted', 'rejected', 'notified', 'draft'], true)) {
				$query->where('fatturapa_status', $fatturapaFilter);
			}
		}

		if ($search) {
			$statusIt = [
				'draft' => 'Bozza',
				'sent' => 'Inviata',
				'paid' => 'Pagata',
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
				$q->where('invoice_number', 'like', "%{$search}%")
				  ->orWhere('status', 'like', "%{$search}%")
				  ->when(!empty($matchingStatusCodes), function ($qs) use ($matchingStatusCodes) {
					  $qs->orWhereIn('status', $matchingStatusCodes);
				  })
				  ->orWhereHas('customer', function ($qc) use ($search) {
					  $qc->where('company_name', 'like', "%{$search}%");
				  });
			});
		}

		$allowedSorts = ['id', 'invoice_number', 'invoice_date', 'total', 'status', 'created_at', 'customer'];

		if (in_array($sort, $allowedSorts, true)) {
			if ($sort === 'customer') {
				$query->leftJoin('subjects as customers', 'invoices.customer_id', '=', 'customers.id')
					  ->select('invoices.*')
					  ->orderBy('customers.company_name', $direction);
			} else {
				$query->orderBy($sort, $direction);
			}
		}

		$invoices = $query->with(['customer', 'latestFatturapaNotification'])->paginate($perPage)->appends(request()->query());

		return view('invoices.index', compact('invoices'));
	}

	public function create()
	{
		$customers = Customer::all();
		$products = Product::with(['serials:id,product_id,serial_number'])->get();
		$natures = Nature::orderBy('nome')->get(['id', 'nome', 'rif_legge']);
		$availableAdvanceInvoices = Invoice::query()
			->where('is_advance', true)
			->whereNull('final_invoice_id')
			->with('customer')
			->orderByDesc('invoice_date')
			->get();

		$productCatalog = $products->map(function ($p) {
			return [
				'id' => $p->id,
				'sku' => $p->sku,
				'name' => $p->name,
				'barcode' => $p->barcode,
				'description' => $p->description,
				'selling_price' => $p->selling_price,
				'vat_rate' => $p->vat_rate,
				'nature_id' => $p->nature_id,
				'serials' => $p->serials ? $p->serials->pluck('serial_number')->filter()->values()->all() : [],
			];
		})->values()->all();

		$year = now()->year;

		$seqs = Invoice::whereYear('invoice_date', $year)
			->pluck('invoice_number')
			->filter()
			->map(function ($num) {
				$pos = strrpos($num, '-');
				return $pos !== false ? (int) substr($num, $pos + 1) : 0;
			})->toArray();

		$nextInvoiceNumber = $this->nextInvoiceNumberForYear($year, $seqs);
		$invoiceNumberingConfig = [
			'start_year' => config('accounting.document_numbering.start_year'),
			'invoice_start' => (int) config('accounting.document_numbering.invoice_start', 1),
		];

		$invoices = Invoice::whereNotNull('invoice_number')->get(['invoice_number', 'invoice_date']);
		$invoiceSeqs = [];
		foreach ($invoices as $d) {
			$y = $d->invoice_date ? \Carbon\Carbon::parse($d->invoice_date)->year : now()->year;
			$pos = strrpos($d->invoice_number, '-');
			$s = $pos !== false ? (int) substr($d->invoice_number, $pos + 1) : 0;
			$invoiceSeqs[$y][] = $s;
		}

		return view('invoices.create', compact('customers', 'products', 'natures', 'productCatalog', 'nextInvoiceNumber', 'invoiceSeqs', 'availableAdvanceInvoices', 'invoiceNumberingConfig'));
	}

	public function create2()
	{
		$customers = Customer::all();
		$products = Product::with(['serials:id,product_id,serial_number'])->get();
		$natures = Nature::orderBy('nome')->get(['id', 'nome', 'rif_legge']);

		$productCatalog = $products->map(function ($p) {
			return [
				'id' => $p->id,
				'sku' => $p->sku,
				'name' => $p->name,
				'barcode' => $p->barcode,
				'description' => $p->description,
				'selling_price' => $p->selling_price,
				'vat_rate' => $p->vat_rate,
				'nature_id' => $p->nature_id,
				'serials' => $p->serials ? $p->serials->pluck('serial_number')->filter()->values()->all() : [],
			];
		})->values()->all();

		$year = now()->year;

		$seqs = Invoice::whereYear('invoice_date', $year)
			->pluck('invoice_number')
			->filter()
			->map(function ($num) {
				$pos = strrpos($num, '-');
				return $pos !== false ? (int) substr($num, $pos + 1) : 0;
			})->toArray();

		$nextInvoiceNumber = $this->nextInvoiceNumberForYear($year, $seqs);
		$invoiceNumberingConfig = [
			'start_year' => config('accounting.document_numbering.start_year'),
			'invoice_start' => (int) config('accounting.document_numbering.invoice_start', 1),
		];

		$invoices = Invoice::whereNotNull('invoice_number')->get(['invoice_number', 'invoice_date']);
		$invoiceSeqs = [];
		foreach ($invoices as $d) {
			$y = $d->invoice_date ? \Carbon\Carbon::parse($d->invoice_date)->year : now()->year;
			$pos = strrpos($d->invoice_number, '-');
			$s = $pos !== false ? (int) substr($d->invoice_number, $pos + 1) : 0;
			$invoiceSeqs[$y][] = $s;
		}

		return view('invoices.create2', compact('customers', 'natures', 'productCatalog', 'nextInvoiceNumber', 'invoiceSeqs', 'invoiceNumberingConfig'));
	}

	public function customerShippingAddresses(Request $request)
	{
		$data = $request->validate([
			'customer_name' => 'required|string|max:255|exists:subjects,company_name',
		]);

		$customer = Customer::where('company_name', $data['customer_name'])->firstOrFail();

		$addresses = Address::query()
			->where('customer_id', $customer->id)
			->ofType('SHIPPING')
			->orderByDesc('is_default')
			->orderBy('address_id')
			->get();

		$formatted = $addresses->map(function (Address $a) {
			$street = trim(($a->street ?? '') . (empty($a->street_number) ? '' : ' ' . $a->street_number));
			$cityLine = trim(($a->zip_code ?? '') . ' ' . ($a->city ?? ''));
			if (!empty($a->province)) {
				$cityLine = trim($cityLine . ' (' . strtoupper((string) $a->province) . ')');
			}

			$parts = array_values(array_filter([
				$a->recipient_name ? (string) $a->recipient_name : null,
				$street,
				$a->additional_info ? (string) $a->additional_info : null,
				$cityLine,
				(!empty($a->country_code) && strtoupper((string) $a->country_code) !== 'IT') ? strtoupper((string) $a->country_code) : null,
			], fn ($v) => $v !== null && trim((string) $v) !== ''));

			return [
				'id' => (int) $a->address_id,
				'label' => implode(' — ', $parts),
				'is_default' => (bool) $a->is_default,
			];
		})->values();

		return response()->json([
			'customer_id' => (int) $customer->id,
			'addresses' => $formatted,
		]);
	}

	public function store(InvoiceRequest $request)
	{
		$data = $request->validated();
		$isAdvance = filter_var($request->input('is_advance', false), FILTER_VALIDATE_BOOLEAN);
		$advanceInvoiceIds = collect((array) $request->input('advance_invoice_ids', []))
			->filter()
			->map(fn ($id) => (int) $id)
			->unique()
			->values();

		$customer = Customer::where('company_name', $data['customer_name'])->firstOrFail();

		$shippingAddressId = $request->filled('shipping_address_id')
			? (int) $request->input('shipping_address_id')
			: null;

		if (!is_null($shippingAddressId)) {
			$ok = Address::query()
				->where('address_id', $shippingAddressId)
				->where('customer_id', $customer->id)
				->ofType('SHIPPING')
				->exists();
			if (!$ok) {
				throw ValidationException::withMessages([
					'shipping_address_id' => 'Indirizzo di spedizione non valido per il cliente selezionato.',
				]);
			}
		}

		$warnings = [];
		$invoice = null;
		DB::transaction(function () use ($request, $data, $customer, $shippingAddressId, $isAdvance, $advanceInvoiceIds, &$invoice, &$warnings) {
			$total = $isAdvance
				? (float) $request->input('advance_amount', 0)
				: (float) $request->input('total', 0);

			$invoice = Invoice::create([
				'customer_id' => $customer->id,
				'shipping_address_id' => $shippingAddressId,
				'invoice_date' => $data['invoice_date'],
				'total' => $total,
				'status' => $data['status'],
				'is_advance' => $isAdvance,
				'advance_amount' => $isAdvance ? $total : null,
				'notes' => $request->input('notes'),
			]);

			if ($request->filled('invoice_number')) {
				$invoice->invoice_number = $request->input('invoice_number');
				$invoice->saveQuietly();
			}

			if ($isAdvance) {
				$placeholderProduct = $this->resolveAdvancePlaceholderProduct();
				$invoice->items()->create([
					'product_id' => $placeholderProduct->id,
					'nameproduct' => 'Acconto',
					'description' => 'Fattura d\'acconto',
					'sku' => $placeholderProduct->sku,
					'barcode' => $placeholderProduct->barcode,
					'quantity' => 1,
					'price' => $total,
					'vat_rate' => $placeholderProduct->vat_rate ?? 22,
					'nature_id' => $this->resolveNatureIdForItem(['vat_rate' => $placeholderProduct->vat_rate ?? 22], $placeholderProduct),
					'subtotal' => $total,
				]);
			} elseif ($request->has('items')) {
				foreach ((array) $request->items as $itemData) {
					if (empty($itemData['product_id'])) {
						continue;
					}
					$product = Product::findOrFail((int) $itemData['product_id']);
					$resolvedName = (string) ($product->name ?? '');
					$itemData['nameproduct'] = function_exists('mb_substr')
						? mb_substr($resolvedName, 0, 100)
						: substr($resolvedName, 0, 100);
					$itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
					$itemData['nature_id'] = $this->resolveNatureIdForItem($itemData, $product);
					$itemData['description'] = $itemData['description'] ?? $product->description ?? null;
					$itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
					$itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;
					unset($itemData['product_name']);
					$invoice->items()->create($itemData);
				}

				$warnings = (new ProductSerialInvoiceLinker())->syncForInvoice($invoice);
			}

			if (!$isAdvance && $advanceInvoiceIds->isNotEmpty()) {
				$advances = Invoice::query()
					->whereIn('id', $advanceInvoiceIds->all())
					->where('is_advance', true)
					->whereNull('final_invoice_id')
					->where('customer_id', $customer->id)
					->lockForUpdate()
					->get();

				if ($advances->count() !== $advanceInvoiceIds->count()) {
					throw ValidationException::withMessages([
						'advance_invoice_ids' => 'Una o più fatture d\'acconto non sono disponibili per la compensazione.',
					]);
				}

				$totalAdvances = (float) $advances->sum(fn ($inv) => (float) ($inv->advance_amount ?? $inv->total));
				if ($totalAdvances > (float) $invoice->total) {
					throw ValidationException::withMessages([
						'advance_invoice_ids' => 'Il totale degli acconti selezionati supera il totale della fattura finale.',
					]);
				}

				foreach ($advances as $advanceInvoice) {
					$usedAmount = (float) ($advanceInvoice->advance_amount ?? $advanceInvoice->total);
					$invoice->advanceRelations()->create([
						'advance_invoice_id' => $advanceInvoice->id,
						'amount_used' => $usedAmount,
					]);

					$advanceInvoice->final_invoice_id = $invoice->id;
					$advanceInvoice->save();
				}
			}
		});

		if (!$invoice instanceof Invoice) {
			throw ValidationException::withMessages([
				'invoice' => 'Errore durante la creazione della fattura.',
			]);
		}

		$invoice->refresh();

		$redirect = redirect()->route('invoices.index')
			->with('success', 'Fattura creata con successo.');

		if (!empty($warnings)) {
			$redirect->with('warning', implode(' ', $warnings));
		}

		return $redirect;
	}

	public function show(string $id)
	{
		$invoice = Invoice::with('customer', 'shippingAddress', 'items.product', 'order', 'ddts', 'advanceInvoices', 'finalInvoice', 'payments')->findOrFail($id);

		$fatturapaNotifications = $invoice->fatturapaNotifications()
			->latest('received_at')
			->limit(10)
			->get();

		$featureDdtFromInvoiceEnabled = (bool) config('features.ddt_from_invoice');
		$shippingAddresses = collect();
		$shippedByInvoiceItemId = [];
		$hasRemaining = false;

		if ($featureDdtFromInvoiceEnabled) {
			$shippingAddresses = Address::query()
				->where('customer_id', $invoice->customer_id)
				->ofType('SHIPPING')
				->orderByDesc('is_default')
				->orderBy('address_id')
				->get();

			$itemIds = $invoice->items->pluck('id')->filter()->values();
			if ($itemIds->isNotEmpty()) {
				$shippedByInvoiceItemId = DB::table('ddt_items')
					->select('invoice_item_id', DB::raw('SUM(quantity) as shipped'))
					->whereIn('invoice_item_id', $itemIds->all())
					->whereNotNull('invoice_item_id')
					->groupBy('invoice_item_id')
					->pluck('shipped', 'invoice_item_id')
					->toArray();
			}

			$hasRemaining = $invoice->items->sum(function ($it) use ($shippedByInvoiceItemId) {
				$shipped = round((float) ($shippedByInvoiceItemId[$it->id] ?? 0), 3);
				return max(0, round((float) $it->quantity - $shipped, 3));
			}) > 0;
		}

		return view('invoices.show', compact('invoice', 'fatturapaNotifications', 'featureDdtFromInvoiceEnabled', 'shippingAddresses', 'shippedByInvoiceItemId', 'hasRemaining'));
	}

	public function storeDdt(Request $request, Invoice $invoice, CreateDdtFromInvoice $service)
	{
		if (!(bool) config('features.ddt_from_invoice')) {
			abort(404);
		}

		$request->validate([
			'ddt_date' => 'nullable|date',
			'notes' => 'nullable|string',
			'shipping_address_id' => 'required|integer|exists:addresses,address_id',
			'ship' => 'array',
		]);

		$invoice->loadMissing('items.product', 'customer');

		$shippingAddressId = (int) $request->input('shipping_address_id');
		$ok = Address::query()
			->where('address_id', $shippingAddressId)
			->where('customer_id', $invoice->customer_id)
			->ofType('SHIPPING')
			->exists();
		if (!$ok) {
			throw ValidationException::withMessages([
				'shipping_address_id' => 'Indirizzo di consegna non valido per il cliente selezionato.',
			]);
		}

		$ship = $request->input('ship', []);

		// Basic numeric validation per field (allow 0 to skip)
		foreach ($ship as $invoiceItemId => $qty) {
			if ($qty === null || $qty === '') {
				continue;
			}
			if (!is_numeric($qty) || (float) $qty < 0 || !preg_match('/^\d+(\.\d{1,3})?$/', (string) $qty)) {
				throw ValidationException::withMessages([
					'ship' => 'Le quantità da spedire devono essere numeriche, >= 0 e con massimo 3 decimali.'
				]);
			}
		}

		$ddt = $service->execute($invoice, is_array($ship) ? $ship : [], [
			'ddt_date' => $request->input('ddt_date', now()),
			'notes' => $request->input('notes'),
			'status' => 'draft',
			'shipping_address_id' => $shippingAddressId,
		]);

		return redirect()->route('ddts.show', $ddt)->with('success', 'DDT creato correttamente dalla fattura.');
	}

	public function storeFromDdts(Request $request, CreateInvoiceFromDdts $service)
	{
		$request->validate([
			'ddt_ids' => 'required|array|min:1',
			'ddt_ids.*' => 'integer|exists:ddts,id',
		]);

		$ddts = Ddt::whereIn('id', $request->ddt_ids)->get();
		$invoice = $service->execute($ddts);
		$warnings = (new ProductSerialInvoiceLinker())->syncForInvoice($invoice);

		$redirect = redirect()->route('invoices.edit', $invoice)
			->with('success', 'Fattura creata correttamente dai DDT selezionati.');

		if (!empty($warnings)) {
			$redirect->with('warning', implode(' ', $warnings));
		}

		return $redirect;
	}

	public function edit(string $id)
	{
		$invoice = Invoice::with('customer', 'items.product', 'advanceInvoices')->findOrFail($id);
		$customers = Customer::all();
		$products = Product::with(['serials:id,product_id,serial_number'])->get();
		$natures = Nature::orderBy('nome')->get(['id', 'nome', 'rif_legge']);
		$availableAdvanceInvoices = Invoice::query()
			->where(function ($query) use ($invoice) {
				$query->where(function ($q) {
					$q->where('is_advance', true)->whereNull('final_invoice_id');
				})->orWhereIn('id', $invoice->advanceInvoices()->pluck('invoices.id')->all());
			})
			->with('customer')
			->orderByDesc('invoice_date')
			->get();

		$productCatalog = $products->map(function ($p) {
			return [
				'id' => $p->id,
				'sku' => $p->sku,
				'name' => $p->name,
				'barcode' => $p->barcode,
				'description' => $p->description,
				'selling_price' => $p->selling_price,
				'vat_rate' => $p->vat_rate,
				'nature_id' => $p->nature_id,
				'serials' => $p->serials ? $p->serials->pluck('serial_number')->filter()->values()->all() : [],
			];
		})->values()->all();

		$invoiceYear = $invoice->invoice_date ? \Carbon\Carbon::parse($invoice->invoice_date)->year : now()->year;

		$seqs = Invoice::whereYear('invoice_date', $invoiceYear)
			->where('id', '!=', $invoice->id)
			->pluck('invoice_number')
			->filter()
			->map(function ($num) {
				$pos = strrpos($num, '-');
				return $pos !== false ? (int) substr($num, $pos + 1) : 0;
			})->toArray();

		$year = $invoiceYear;
		$nextInvoiceNumber = $this->nextInvoiceNumberForYear($year, $seqs);
		$invoiceNumberingConfig = [
			'start_year' => config('accounting.document_numbering.start_year'),
			'invoice_start' => (int) config('accounting.document_numbering.invoice_start', 1),
		];

		$invoices = Invoice::whereNotNull('invoice_number')->get(['invoice_number', 'invoice_date']);
		$invoiceSeqs = [];
		foreach ($invoices as $d) {
			$y = $d->invoice_date ? \Carbon\Carbon::parse($d->invoice_date)->year : now()->year;
			$pos = strrpos($d->invoice_number, '-');
			$s = $pos !== false ? (int) substr($d->invoice_number, $pos + 1) : 0;
			if ($d->id != $invoice->id) {
				$invoiceSeqs[$y][] = $s;
			}
		}

		return view('invoices.edit', compact('invoice', 'customers', 'products', 'natures', 'productCatalog', 'nextInvoiceNumber', 'invoiceSeqs', 'availableAdvanceInvoices', 'invoiceNumberingConfig'));
	}

	public function update(InvoiceRequest $request, string $id)
	{
		$data = $request->validated();
		$invoice = Invoice::findOrFail($id);
		$isAdvance = filter_var($request->input('is_advance', false), FILTER_VALIDATE_BOOLEAN);

		if ($invoice->isAdvance() && ($invoice->final_invoice_id || $invoice->usedInAdvanceRelations()->exists())) {
			throw ValidationException::withMessages([
				'invoice' => 'Non puoi modificare una fattura d\'acconto già collegata a una fattura finale.',
			]);
		}

		$customer = Customer::where('company_name', $data['customer_name'])->firstOrFail();

		$shippingAddressId = $request->filled('shipping_address_id')
			? (int) $request->input('shipping_address_id')
			: null;

		if (!is_null($shippingAddressId)) {
			$ok = Address::query()
				->where('address_id', $shippingAddressId)
				->where('customer_id', $customer->id)
				->ofType('SHIPPING')
				->exists();
			if (!$ok) {
				throw ValidationException::withMessages([
					'shipping_address_id' => 'Indirizzo di spedizione non valido per il cliente selezionato.',
				]);
			}
		}

		$invoice->update([
			'customer_id' => $customer->id,
			'shipping_address_id' => $shippingAddressId,
			'invoice_date' => $data['invoice_date'],
			'total' => $isAdvance ? (float) $request->input('advance_amount', 0) : (float) $request->input('total', 0),
			'status' => $data['status'],
			'is_advance' => $isAdvance,
			'advance_amount' => $isAdvance ? (float) $request->input('advance_amount', 0) : null,
			'notes' => $request->input('notes'),
		]);

		if ($request->filled('invoice_number')) {
			$invoice->invoice_number = $request->invoice_number;
			$invoice->saveQuietly();
		}

		$invoice->items()->delete();
		$warnings = [];

		if ($isAdvance) {
			$placeholderProduct = $this->resolveAdvancePlaceholderProduct();
			$invoice->items()->create([
				'product_id' => $placeholderProduct->id,
				'nameproduct' => 'Acconto',
				'description' => 'Fattura d\'acconto',
				'sku' => $placeholderProduct->sku,
				'barcode' => $placeholderProduct->barcode,
				'quantity' => 1,
				'price' => (float) ($invoice->advance_amount ?? $invoice->total),
				'vat_rate' => $placeholderProduct->vat_rate ?? 22,
				'nature_id' => $this->resolveNatureIdForItem(['vat_rate' => $placeholderProduct->vat_rate ?? 22], $placeholderProduct),
				'subtotal' => (float) ($invoice->advance_amount ?? $invoice->total),
			]);
		} elseif ($request->has('items')) {
			foreach ((array) $request->items as $itemData) {
				if (empty($itemData['product_id'])) {
					continue;
				}
				$product = Product::findOrFail((int) $itemData['product_id']);
				$resolvedName = (string) ($product->name ?? '');
				$itemData['nameproduct'] = function_exists('mb_substr')
					? mb_substr($resolvedName, 0, 100)
					: substr($resolvedName, 0, 100);
				$itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
				$itemData['nature_id'] = $this->resolveNatureIdForItem($itemData, $product);
				$itemData['description'] = $itemData['description'] ?? $product->description ?? null;
				$itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
				$itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;
				unset($itemData['product_name']);
				$invoice->items()->create($itemData);
			}

			$warnings = (new ProductSerialInvoiceLinker())->syncForInvoice($invoice);
		}

		$redirect = redirect()->route('invoices.index')
			->with('success', 'Fattura aggiornata con successo.');

		if (!empty($warnings)) {
			$redirect->with('warning', implode(' ', $warnings));
		}

		return $redirect;
	}

	public function destroy(string $id)
	{
		$invoice = Invoice::findOrFail($id);
		if (!$invoice->canBeDeleted()) {
			return redirect()->route('invoices.index')->withErrors([
				'invoice' => 'La fattura non può essere eliminata perché è coinvolta in relazioni di acconto/saldo.',
			]);
		}
		$invoice->delete();

		return redirect()->route('invoices.index')->with('success', 'Fattura eliminata con successo.');
	}

	public function pdf(string $id)
	{
		$invoice = Invoice::with('customer', 'shippingAddress', 'items.product', 'advanceInvoices')->findOrFail($id);

		if (!$invoice->isAdvance() && $invoice->advanceInvoices->isNotEmpty()) {
			$advanceCompensation = (float) $invoice->advanceInvoices->sum(function ($advance) {
				return (float) ($advance->pivot->amount_used ?? ($advance->advance_amount ?? $advance->total ?? 0));
			});

			$invoice->total = round(max(0, (float) $invoice->total - $advanceCompensation), 2);
		}

		$companyData = $this->companyService->getCompanyDataForPdf();

		$pdf = PDF::loadView('invoices.pdf', compact('invoice', 'companyData'))
			->setOption('enable_php', true)
			->setPaper('a4', 'portrait');

		$filename = 'invoice_' . ($invoice->invoice_number ?: $invoice->id) . '.pdf';
		return $pdf->stream($filename);
	}

	public function sendPdfEmail(string $id)
	{
		$invoice = Invoice::with('customer', 'shippingAddress', 'items.product', 'advanceInvoices')->findOrFail($id);

		$email = trim((string) ($invoice->customer?->email ?? ''));
		if ($email === '') {
			return redirect()->back()->with('error', 'Impossibile inviare: il cliente non ha un indirizzo email.');
		}

		if (!$invoice->isAdvance() && $invoice->advanceInvoices->isNotEmpty()) {
			$advanceCompensation = (float) $invoice->advanceInvoices->sum(function ($advance) {
				return (float) ($advance->pivot->amount_used ?? ($advance->advance_amount ?? $advance->total ?? 0));
			});

			$invoice->total = round(max(0, (float) $invoice->total - $advanceCompensation), 2);
		}

		$companyData = $this->companyService->getCompanyDataForPdf();

		$pdf = PDF::loadView('invoices.pdf', compact('invoice', 'companyData'))
			->setOption('enable_php', true)
			->setPaper('a4', 'portrait');

		$filename = 'invoice_' . ($invoice->invoice_number ?: $invoice->id) . '.pdf';

		try {
			$pdfContent = $pdf->output();

			Mail::to($email)->send(new InvoicePdfMail(
				invoice: $invoice,
				pdfContent: $pdfContent,
				filename: $filename,
			));
		} catch (\Throwable $e) {
			Log::warning('Impossibile inviare fattura via email', [
				'invoice_id' => $invoice->id,
				'email' => $email,
				'error' => $e->getMessage(),
			]);

			return redirect()->back()->with('error', 'Invio email non riuscito. Controlla la configurazione mail e riprova.');
		}

		return redirect()->back()->with('success', 'Fattura inviata via email a ' . $email . '.');
	}

	public function generateXml(string $id)
	{
		$invoice = Invoice::with('customer', 'items.product.nature', 'items.nature', 'advanceInvoices')->findOrFail($id);

		// helper: sanitize VAT (remove IT prefix and non-digits)
		$sanitizeVat = function ($vat) {
			if (!$vat) return null;
			$vat = trim($vat);
			$vat = preg_replace('/^IT/i', '', $vat);
			$digits = preg_replace('/[^0-9]/', '', $vat);
			return $digits ?: null;
		};

		// Company data MUST come from CompanySetting (no env fallbacks)
		$company = \App\Models\CompanySetting::active() ?? \App\Models\CompanySetting::first();
		if (!$company) {
			$companyEditUrl = route('company.edit');
			$message = '<div class="fw-bold mb-1">Impossibile generare l\'XML: configurazione Azienda mancante.</div>'
				. '<div class="mb-2">Per procedere devi prima inserire i dati aziendali.</div>'
				. '<div>Vai su <a href="' . htmlspecialchars($companyEditUrl, ENT_QUOTES, 'UTF-8') . '">Azienda → Modifica</a>.</div>';
			return redirect()->back()->with('error_html', $message);
		}

		$sellerVat = $sanitizeVat($company->vat_number);
		$sellerAddress = $company->legalAddress() ?? $company->defaultAddress();
		$sellerAddressLine = $sellerAddress ? trim((string) ($sellerAddress->address ?? '')) : null;
		$sellerCap = $sellerAddress ? ($sellerAddress->postal_code ?? null) : null;
		$sellerCity = $sellerAddress ? ($sellerAddress->city ?? null) : null;
		$sellerProvince = $sellerAddress ? ($sellerAddress->province ?? null) : null;
		$sellerCountry = $sellerAddress ? ($sellerAddress->country ?? 'IT') : null;

		$companyMissing = [];
		if (empty($company->company_name)) $companyMissing[] = 'Ragione sociale';
		if (empty($company->vat_number) || empty($sellerVat)) $companyMissing[] = 'Partita IVA';
		if (!$sellerAddress) $companyMissing[] = 'Sede legale/indirizzo azienda';
		if ($sellerAddress) {
			if (empty($sellerAddressLine)) $companyMissing[] = 'Indirizzo azienda';
			if (empty($sellerCap)) $companyMissing[] = 'CAP azienda';
			if (empty($sellerCity)) $companyMissing[] = 'Comune azienda';
			if (empty($sellerProvince)) $companyMissing[] = 'Provincia azienda';
			if (empty($sellerCountry)) $companyMissing[] = 'Nazione azienda';
		}
		if (!empty($companyMissing)) {
			$companyEditUrl = route('company.edit');
			$items = '';
			foreach ($companyMissing as $fieldLabel) {
				$items .= '<li>' . htmlspecialchars((string) $fieldLabel, ENT_QUOTES, 'UTF-8') . '</li>';
			}
			$message = '<div class="fw-bold mb-1">Impossibile generare l\'XML: configurazione Azienda incompleta.</div>'
				. '<div class="mb-2">Campi mancanti:</div>'
				. '<ul class="mb-2">' . $items . '</ul>'
				. '<div>Apri <a href="' . htmlspecialchars($companyEditUrl, ENT_QUOTES, 'UTF-8') . '">Azienda → Modifica</a> e completa i dati.</div>';
			return redirect()->back()->with('error_html', $message);
		}

		// Run stricter validations
		$codiceDestinatario = optional($invoice->customer)->sdi_code
			?? config('fatturapa.xml.default_codice_destinatario', '0000000');

		$validationErrors = $this->validateFatturaData($invoice, $company, [
			'codice_destinatario' => $codiceDestinatario,
		]);
		if (!empty($validationErrors)) {
			return redirect()->back()->withErrors($validationErrors)->withInput();
		}

		$generator = new FatturaXmlGenerator($invoice);
		$xmlString = $generator->generate();
		$filename = $generator->getFileName();
		return response($xmlString, 200, [
			'Content-Type' => 'application/xml',
			'Content-Disposition' => 'attachment; filename="'.$filename.'"',
		]);
	}

	private function resolveNatureIdForItem(array $itemData, Product $product): ?int
	{
		$vatRate = $itemData['vat_rate'] ?? $product->vat_rate ?? null;
		$vatValue = is_numeric($vatRate) ? (float) $vatRate : 0.0;

		if ((float) $vatValue !== 0.0) {
			return null;
		}

		$natureId = $itemData['nature_id'] ?? $product->nature_id ?? null;

		return $natureId ? (int) $natureId : null;
	}

	/**
	 * Validate invoice and related data before XML generation.
	 * Returns an array of error messages (empty if ok).
	 */
	private function validateFatturaData(Invoice $invoice, $company = null, array $context = []): array
	{
		$errors = [];
		$normalizeNatureCode = static function ($natureCode): string {
			$normalizedNatureCode = strtoupper(trim((string) $natureCode));
			if ($normalizedNatureCode !== '' && !str_starts_with($normalizedNatureCode, 'N')) {
				$normalizedNatureCode = 'N' . $normalizedNatureCode;
			}

			return $normalizedNatureCode;
		};
		// CodiceDestinatario: must be 7 chars (or PEC handled separately)
		$codDest = $context['codice_destinatario'] ?? null;
		if (empty($codDest)) {
			$errors[] = 'Codice destinatario mancante.';
		} else {
			if (!preg_match('/^[A-Za-z0-9]{7}$/', $codDest) && $codDest !== '0000000') {
				$errors[] = 'Codice destinatario non valido: normalmente 7 caratteri alfanumerici o 0000000.';
			}
		}

		// Invoice basic
		if (empty($invoice->invoice_number) && empty($invoice->id)) {
			$errors[] = 'Numero fattura mancante.';
		}
		if (empty($invoice->invoice_date)) {
			$errors[] = 'Data fattura mancante.';
		}

		// Customer validations
		$customer = $invoice->customer;
		if (!$customer) {
			$errors[] = 'Cliente non assegnato alla fattura.';
		} else {
			// VAT or tax code
			if (!empty($customer->vat_number)) {
				$cv = preg_replace('/[^0-9]/', '', $customer->vat_number);
				if (!preg_match('/^[0-9]{11}$/', $cv)) {
					$errors[] = 'Partita IVA cliente non valida (deve essere 11 cifre).';
				}
			} elseif (!empty($customer->tax_code)) {
				if (!preg_match('/^[A-Za-z0-9]{16}$/', $customer->tax_code)) {
					$errors[] = 'Codice fiscale cliente non valido (atteso 16 caratteri).';
				}
			} else {
				$errors[] = 'Cliente privo di codice fiscale o partita IVA.';
			}
		}

		// Items
		if ($invoice->items->isEmpty()) {
			$errors[] = 'La fattura non contiene righe (items).';
		} else {
			$requiresIntentDeclarationData = false;
			foreach ($invoice->items as $i => $item) {
				$idx = $i + 1;
				if (!is_numeric($item->quantity)) {
					$errors[] = "Riga {$idx}: quantità non numerica.";
				}
				if (!is_numeric($item->price)) {
					$errors[] = "Riga {$idx}: prezzo non numerico.";
				}
				if (!is_numeric($item->subtotal)) {
					$errors[] = "Riga {$idx}: subtotale non numerico.";
				}
				$aliquota = $item->vat_rate ?? optional($item->product)->vat_rate ?? null;
				if ($aliquota === null) {
					$errors[] = "Riga {$idx}: aliquota IVA mancante.";
				}

				$natureCode = $item->nature->nome ?? optional(optional($item->product)->nature)->nome ?? null;
				if ((float) $aliquota === 0.0 && $normalizeNatureCode($natureCode) === 'N3.5') {
					$requiresIntentDeclarationData = true;
				}
			}

			if ($requiresIntentDeclarationData) {
				$protocollo = trim((string) ($customer->dichiarazione_intento_protocollo ?? ''));
				if ($protocollo === '') {
					$errors[] = 'Per le righe con Natura N3.5 il cliente deve avere il protocollo della dichiarazione d\'intento.';
				}

				if (empty($customer?->dichiarazione_intento_data)) {
					$errors[] = 'Per le righe con Natura N3.5 il cliente deve avere la data della dichiarazione d\'intento.';
				}
			}
		}

		return $errors;
	}

	private function invoiceBaseSequenceForYear(int $year): int
	{
		$startYear = config('accounting.document_numbering.start_year');
		$isConfiguredYear = is_numeric($startYear) && (int) $startYear === $year;

		if (!$isConfiguredYear) {
			return 1;
		}

		return max(1, (int) config('accounting.document_numbering.invoice_start', 1));
	}

	private function nextInvoiceNumberForYear(int $year, array $seqs): string
	{
		$seq = $this->invoiceBaseSequenceForYear($year);

		while (in_array($seq, $seqs, true)) {
			$seq++;
		}

		return sprintf('FAT%d-%06d', $year, $seq);
	}

	private function resolveAdvancePlaceholderProduct(): Product
	{
		$placeholderSku = 'ACCONTO-SERVIZIO';
		$placeholderBarcode = 'ACCONTO-SERVIZIO';

		$product = Product::query()->where('sku', $placeholderSku)->first();
		if ($product) {
			return $product;
		}

		return Product::create([
			'sku' => $placeholderSku,
			'barcode' => $placeholderBarcode,
			'name' => 'Voce acconto',
			'description' => 'Voce descrittiva per fatture d\'acconto',
			'cost_price' => 0,
			'selling_price' => 0,
			'vat_rate' => 22,
			'stock' => 0,
			'is_active' => true,
		]);
	}
}
