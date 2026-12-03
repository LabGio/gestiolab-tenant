<?php

namespace App\Http\Controllers;

use App\Mail\InvoicePdfMail;
use App\Http\Requests\InvoiceRequest;
use App\Models\Invoice;
use App\Models\Customer;
use App\Models\Address;
use App\Models\CompanySetting;
use App\Models\CodiceIva;
use App\Models\Conto;
use App\Models\DdtItem;
use App\Models\Nature;
use App\Models\PaymentMethod;
use App\Models\PianoDeiConti;
use App\Models\Product;
use App\Services\CompanyService;
use App\Services\Accounting\AccountingService;
use App\Services\CreateDdtFromInvoice;
use App\Services\CreateInvoiceFromDdts;
use App\Services\FatturaXmlGenerator;
use App\Services\FatturaXmlPreflightService;
use App\Services\InvoiceScadenzaService;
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
				$query->where(function ($q) {
					$q->whereNull('fatturapa_key')
					  ->orWhere('fatturapa_status', 'discarded');
				});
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
			} elseif (in_array($fatturapaFilter, ['sent', 'accepted', 'rejected', 'discarded', 'notified', 'draft'], true)) {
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
		$paymentMethods = PaymentMethod::query()->where('is_active', true)->orderBy('name')->get();
		$products = Product::with(['serials:id,product_id,serial_number'])->get();
		$natures = Nature::orderBy('nome')->get(['id', 'nome', 'rif_legge']);
		$codiciIva = CodiceIva::query()
			->where('is_active', true)
			->whereIn('scope', [CodiceIva::SCOPE_SALE, CodiceIva::SCOPE_BOTH])
			->orderBy('code')
			->get(['id', 'code', 'description', 'rate', 'nature', 'special_rule']);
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

		return view('invoices.create', compact('customers', 'paymentMethods', 'products', 'natures', 'codiciIva', 'productCatalog', 'nextInvoiceNumber', 'invoiceSeqs', 'availableAdvanceInvoices', 'invoiceNumberingConfig'));
	}

	public function create2()
	{
		$customers = Customer::all();
		$paymentMethods = PaymentMethod::query()->where('is_active', true)->orderBy('name')->get();
		$products = Product::with(['serials:id,product_id,serial_number'])->get();
		$natures = Nature::orderBy('nome')->get(['id', 'nome', 'rif_legge']);
		$codiciIva = CodiceIva::query()
			->where('is_active', true)
			->whereIn('scope', [CodiceIva::SCOPE_SALE, CodiceIva::SCOPE_BOTH])
			->orderBy('code')
			->get(['id', 'code', 'description', 'rate', 'nature', 'special_rule']);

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

		return view('invoices.create2', compact('customers', 'paymentMethods', 'natures', 'codiciIva', 'productCatalog', 'nextInvoiceNumber', 'invoiceSeqs', 'invoiceNumberingConfig'));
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
			$paymentMethodId = $request->filled('payment_method_id')
				? (int) $request->input('payment_method_id')
				: $customer->payment_method_id;

			$total = $isAdvance
				? (float) $request->input('advance_amount', 0)
				: (float) $request->input('total', 0);

			$invoice = Invoice::create([
				'customer_id' => $customer->id,
				'shipping_address_id' => $shippingAddressId,
				'payment_method_id' => $paymentMethodId,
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
					$itemData = $this->applyVatCodeToItemData($itemData, $product);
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

			(new InvoiceScadenzaService())->syncForInvoice($invoice->fresh(['paymentMethod', 'payments', 'advanceRelations']));

			if (app(\App\Services\TenantFeatures::class)->enabled('accounting')) {
				(new AccountingService())->registerPrimaNotaFromInvoice($invoice->fresh(['customer', 'items.nature']));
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
		$invoice = Invoice::with('customer.paymentMethod', 'shippingAddress', 'paymentMethod', 'items.product', 'items.serials', 'order', 'ddts', 'advanceInvoices', 'finalInvoice', 'payments.primaNota', 'payments.scadenze', 'scadenze', 'primaNote.movimenti.conto')->findOrFail($id);
		$company = CompanySetting::active();
		$piano = PianoDeiConti::defaultFor($company);
		$conti = $this->buildPostableAccountsForSelect($piano);

		$fatturapaNotifications = $invoice->fatturapaNotifications()
			->latest('received_at')
			->limit(10)
			->get();

		$featureDdtFromInvoiceEnabled = (bool) app(\App\Services\TenantFeatures::class)->enabled('ddt_from_invoice');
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
					->where('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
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

		return view('invoices.show', compact('invoice', 'fatturapaNotifications', 'featureDdtFromInvoiceEnabled', 'shippingAddresses', 'shippedByInvoiceItemId', 'hasRemaining', 'conti'));
	}

	private function buildPostableAccountsForSelect(PianoDeiConti $piano)
	{
		$allConti = $piano->conti()
			->where('is_active', true)
			->orderBy('code')
			->get(['id', 'parent_id', 'code', 'name', 'is_postable']);

		$contiById = $allConti->keyBy('id');
		$pathCache = [];

		$buildPath = function (int $contoId) use (&$buildPath, &$pathCache, $contiById): array {
			if (isset($pathCache[$contoId])) {
				return $pathCache[$contoId];
			}

			$conto = $contiById->get($contoId);
			if (! $conto) {
				return [];
			}

			$path = [];
			if ($conto->parent_id && $contiById->has($conto->parent_id)) {
				$path = $buildPath((int) $conto->parent_id);
			}

			$path[] = $conto->code . ' ' . $conto->name;

			return $pathCache[$contoId] = $path;
		};

		return $allConti
			->filter(fn ($conto) => $conto->is_postable)
			->map(function ($conto) use ($buildPath) {
				$path = $buildPath((int) $conto->id);
				$parentPath = array_slice($path, 0, -1);

				$conto->select_label = $conto->code . ' — ' . $conto->name;
				$conto->select_hint = empty($parentPath) ? null : implode(' > ', $parentPath);

				return $conto;
			})
			->values();
	}

	public function storeDdt(Request $request, Invoice $invoice, CreateDdtFromInvoice $service)
	{
		if (!(bool) app(\App\Services\TenantFeatures::class)->enabled('ddt_from_invoice')) {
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
		$invoice = Invoice::with('customer', 'paymentMethod', 'items.product', 'items.serials', 'advanceInvoices')->findOrFail($id);
		$customers = Customer::all();
		$paymentMethods = PaymentMethod::query()->where('is_active', true)->orderBy('name')->get();
		$products = Product::with(['serials:id,product_id,serial_number'])->get();
		$natures = Nature::orderBy('nome')->get(['id', 'nome', 'rif_legge']);
		$codiciIva = CodiceIva::query()
			->where('is_active', true)
			->whereIn('scope', [CodiceIva::SCOPE_SALE, CodiceIva::SCOPE_BOTH])
			->orderBy('code')
			->get(['id', 'code', 'description', 'rate', 'nature', 'special_rule']);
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

		return view('invoices.edit', compact('invoice', 'customers', 'paymentMethods', 'products', 'natures', 'codiciIva', 'productCatalog', 'nextInvoiceNumber', 'invoiceSeqs', 'availableAdvanceInvoices', 'invoiceNumberingConfig'));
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
			'payment_method_id' => $request->filled('payment_method_id') ? (int) $request->input('payment_method_id') : $customer->payment_method_id,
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
				$itemData = $this->applyVatCodeToItemData($itemData, $product);
				$itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
				$itemData['nature_id'] = $this->resolveNatureIdForItem($itemData, $product);
				$itemData['description'] = $itemData['description'] ?? $product->description ?? null;
				$itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
				$itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;
				unset($itemData['product_name']);
				$invoice->items()->create($itemData);
			}

			if ($invoice->ddts()->exists()) {
				$this->relinkDdtItemsToInvoiceItems($invoice);
			}

			$warnings = (new ProductSerialInvoiceLinker())->syncForInvoice($invoice);
		}

		(new InvoiceScadenzaService())->syncForInvoice($invoice->fresh(['paymentMethod', 'payments', 'advanceRelations']));

		if (app(\App\Services\TenantFeatures::class)->enabled('accounting')) {
			(new AccountingService())->registerPrimaNotaFromInvoice($invoice->fresh(['customer', 'items.nature']));
		}

		$redirect = redirect()->route('invoices.index')
			->with('success', 'Fattura aggiornata con successo.');

		if (!empty($warnings)) {
			$redirect->with('warning', implode(' ', $warnings));
		}

		return $redirect;
	}

	private function relinkDdtItemsToInvoiceItems(Invoice $invoice): void
	{
		$invoice->loadMissing('items');

		$ddtItems = DdtItem::query()
			->whereHas('ddt', function ($query) use ($invoice) {
				$query->where('invoice_id', $invoice->id);
			})
			->orderBy('ddt_id')
			->orderBy('id')
			->get();

		if ($ddtItems->isEmpty()) {
			return;
		}

		$candidates = $invoice->items->values();
		$usedInvoiceItemIds = [];

		foreach ($ddtItems as $ddtItem) {
			$match = $candidates->first(function ($invoiceItem) use ($ddtItem, $usedInvoiceItemIds) {
				if (in_array($invoiceItem->id, $usedInvoiceItemIds, true)) {
					return false;
				}

				return (int) $invoiceItem->product_id === (int) $ddtItem->product_id
					&& round((float) $invoiceItem->quantity, 3) === round((float) $ddtItem->quantity, 3)
					&& round((float) $invoiceItem->price, 2) === round((float) $ddtItem->price, 2)
					&& round((float) $invoiceItem->subtotal, 2) === round((float) $ddtItem->subtotal, 2);
			});

			if (!$match) {
				$match = $candidates->first(function ($invoiceItem) use ($ddtItem, $usedInvoiceItemIds) {
					if (in_array($invoiceItem->id, $usedInvoiceItemIds, true)) {
						return false;
					}

					return (int) $invoiceItem->product_id === (int) $ddtItem->product_id;
				});
			}

			if ($match) {
				$ddtItem->invoice_item_id = $match->id;
				$ddtItem->save();
				$usedInvoiceItemIds[] = (int) $match->id;
			}
		}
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
		$invoice = Invoice::with('customer.paymentMethod', 'customer.addresses', 'paymentMethod', 'shippingAddress', 'items.nature', 'items.product.nature', 'items.serials', 'advanceInvoices', 'scadenze')->findOrFail($id);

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
		$invoice = Invoice::with('customer.paymentMethod', 'customer.addresses', 'paymentMethod', 'shippingAddress', 'items.nature', 'items.product.nature', 'items.serials', 'advanceInvoices', 'scadenze')->findOrFail($id);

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
		$company = \App\Models\CompanySetting::activeOrFirst();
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
		$customerPec = trim((string) (optional($invoice->customer)->pec ?? ''));
		$customerSdiCode = trim((string) (optional($invoice->customer)->sdi_code ?? ''));
		$codiceDestinatario = $customerSdiCode !== ''
			? $customerSdiCode
			: ($customerPec !== '' ? '0000000' : (string) config('fatturapa.xml.default_codice_destinatario', '0000000'));

		$validationErrors = $this->validateFatturaData($invoice, $company, [
			'codice_destinatario' => $codiceDestinatario,
			'pec_destinatario' => $customerPec,
		]);
		if (!empty($validationErrors)) {
			return redirect()->back()->with('error_html', $this->buildXmlValidationErrorHtml(
				$validationErrors,
				'Impossibile generare l\'XML: dati mancanti o non validi.'
			))->withInput();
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
		if (!empty($itemData['codice_iva_id'])) {
			$vatCode = CodiceIva::query()->find((int) $itemData['codice_iva_id']);
			if ($vatCode) {
				return $this->resolveNatureIdForVatCode($vatCode);
			}
		}

		$vatRate = $itemData['vat_rate'] ?? $product->vat_rate ?? null;
		$vatValue = is_numeric($vatRate) ? (float) $vatRate : 0.0;

		if ((float) $vatValue !== 0.0) {
			return null;
		}

		$natureId = $itemData['nature_id'] ?? $product->nature_id ?? null;

		return $natureId ? (int) $natureId : null;
	}

	private function applyVatCodeToItemData(array $itemData, Product $product): array
	{
		$vatCode = null;

		if (!empty($itemData['codice_iva_id'])) {
			$vatCode = CodiceIva::query()->find((int) $itemData['codice_iva_id']);
		}

		if (!$vatCode) {
			$natureName = '';
			if (!empty($itemData['nature_id'])) {
				$natureName = (string) (Nature::query()->whereKey((int) $itemData['nature_id'])->value('nome') ?? '');
			} elseif (!empty($product->nature_id)) {
				$natureName = (string) (Nature::query()->whereKey((int) $product->nature_id)->value('nome') ?? '');
			}

			$vatCode = $this->resolveCodiceIva(CodiceIva::SCOPE_SALE, (float) ($itemData['vat_rate'] ?? $product->vat_rate ?? 0), $natureName);
			if ($vatCode) {
				$itemData['codice_iva_id'] = $vatCode->id;
			}
		}

		if ($vatCode) {
			$itemData['vat_rate'] = (float) $vatCode->rate;
			$itemData['nature_id'] = $this->resolveNatureIdForVatCode($vatCode);
			$itemData['conto_id'] = $itemData['conto_id'] ?? $vatCode->conto_vendite_id;
		}

		return $itemData;
	}

	private function resolveNatureIdForVatCode(CodiceIva $vatCode): ?int
	{
		$nature = trim((string) ($vatCode->nature ?? ''));
		if ($nature === '') {
			return null;
		}

		return Nature::query()->where('nome', $nature)->value('id');
	}

	private function resolveCodiceIva(string $scope, float $rate, string $nature = ''): ?CodiceIva
	{
		$query = CodiceIva::query()
			->where('is_active', true)
			->whereIn('scope', [$scope, CodiceIva::SCOPE_BOTH])
			->where('rate', round($rate, 2));

		if ($nature !== '') {
			$exact = (clone $query)->where('nature', $nature)->first();
			if ($exact) {
				return $exact;
			}
		}

		return $query->whereNull('nature')->first();
	}

	/**
	 * Validate invoice and related data before XML generation.
	 * Returns an array of error messages (empty if ok).
	 */
	private function validateFatturaData(Invoice $invoice, $company = null, array $context = []): array
	{
		return app(FatturaXmlPreflightService::class)->validateInvoice($invoice, $company);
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
