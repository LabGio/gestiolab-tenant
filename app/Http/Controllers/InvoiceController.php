<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Customer;
use App\Models\Address;
use App\Models\Product;
use App\Services\CompanyService;
use App\Services\CreateDdtFromInvoice;
use App\Services\CreateInvoiceFromDdts;
use App\Services\ProductSerialInvoiceLinker;
use App\Models\Ddt;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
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
				$query->leftJoin('customers', 'invoices.customer_id', '=', 'customers.id')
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

		$seqs = Invoice::whereYear('invoice_date', $year)
			->pluck('invoice_number')
			->filter()
			->map(function ($num) {
				$pos = strrpos($num, '-');
				return $pos !== false ? (int) substr($num, $pos + 1) : 0;
			})->toArray();

		$seq = 1;
		while (in_array($seq, $seqs, true)) {
			$seq++;
		}

		$nextInvoiceNumber = sprintf('FAT%d-%06d', $year, $seq);

		$invoices = Invoice::whereNotNull('invoice_number')->get(['invoice_number', 'invoice_date']);
		$invoiceSeqs = [];
		foreach ($invoices as $d) {
			$y = $d->invoice_date ? \Carbon\Carbon::parse($d->invoice_date)->year : now()->year;
			$pos = strrpos($d->invoice_number, '-');
			$s = $pos !== false ? (int) substr($d->invoice_number, $pos + 1) : 0;
			$invoiceSeqs[$y][] = $s;
		}

		return view('invoices.create', compact('customers', 'products', 'productCatalog', 'nextInvoiceNumber', 'invoiceSeqs'));
	}

	public function create2()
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

		$seqs = Invoice::whereYear('invoice_date', $year)
			->pluck('invoice_number')
			->filter()
			->map(function ($num) {
				$pos = strrpos($num, '-');
				return $pos !== false ? (int) substr($num, $pos + 1) : 0;
			})->toArray();

		$seq = 1;
		while (in_array($seq, $seqs, true)) {
			$seq++;
		}

		$nextInvoiceNumber = sprintf('FAT%d-%06d', $year, $seq);

		$invoices = Invoice::whereNotNull('invoice_number')->get(['invoice_number', 'invoice_date']);
		$invoiceSeqs = [];
		foreach ($invoices as $d) {
			$y = $d->invoice_date ? \Carbon\Carbon::parse($d->invoice_date)->year : now()->year;
			$pos = strrpos($d->invoice_number, '-');
			$s = $pos !== false ? (int) substr($d->invoice_number, $pos + 1) : 0;
			$invoiceSeqs[$y][] = $s;
		}

		return view('invoices.create2', compact('customers', 'productCatalog', 'nextInvoiceNumber', 'invoiceSeqs'));
	}

	public function customerShippingAddresses(Request $request)
	{
		$data = $request->validate([
			'customer_name' => 'required|string|max:255|exists:customers,company_name',
		]);

		$customer = Customer::where('company_name', $data['customer_name'])->firstOrFail();

		$addresses = Address::query()
			->where('customer_id', $customer->id)
			->where('address_type', 'SHIPPING')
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

	public function store(Request $request)
	{
		$request->validate([
			'customer_name' => 'required|string|max:255|exists:customers,company_name',
			'shipping_address_id' => 'nullable|integer|exists:addresses,address_id',
			'invoice_date' => 'required|date',
			'total' => 'required|numeric|min:0',
			'status' => 'required|string|max:255',
			'items' => 'array',
			'items.*.product_id' => 'required|integer|exists:products,id',
			'items.*.description' => 'nullable|string|max:1000',
			'items.*.sku' => 'nullable|string|max:255',
			'items.*.barcode' => 'nullable|string|max:255',
			'items.*.quantity' => 'required|integer|min:1',
			'items.*.price' => 'required|numeric|min:0',
			'items.*.vat_rate' => 'nullable|numeric|min:0',
			'items.*.subtotal' => 'required|numeric|min:0',
		]);

		$customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

		$shippingAddressId = $request->filled('shipping_address_id')
			? (int) $request->input('shipping_address_id')
			: null;

		if (!is_null($shippingAddressId)) {
			$ok = Address::query()
				->where('address_id', $shippingAddressId)
				->where('customer_id', $customer->id)
				->where('address_type', 'SHIPPING')
				->exists();
			if (!$ok) {
				throw ValidationException::withMessages([
					'shipping_address_id' => 'Indirizzo di spedizione non valido per il cliente selezionato.',
				]);
			}
		}

		$invoice = Invoice::create([
			'customer_id' => $customer->id,
			'shipping_address_id' => $shippingAddressId,
			'invoice_date' => $request->invoice_date,
			'total' => $request->total,
			'status' => $request->status,
			'notes' => $request->notes ?? null,
		]);

		if ($request->filled('invoice_number')) {
			$invoice->invoice_number = $request->invoice_number;
			$invoice->saveQuietly();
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
				unset($itemData['product_name']);
				$invoice->items()->create($itemData);
			}
		}

		$warnings = (new ProductSerialInvoiceLinker())->syncForInvoice($invoice);

		$redirect = redirect()->route('invoices.index')
			->with('success', 'Fattura creata con successo.');

		if (!empty($warnings)) {
			$redirect->with('warning', implode(' ', $warnings));
		}

		return $redirect;
	}

	public function show(string $id)
	{
		$invoice = Invoice::with('customer', 'shippingAddress', 'items.product', 'order', 'ddts')->findOrFail($id);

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
				->where('address_type', 'SHIPPING')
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
				$shipped = (int) ($shippedByInvoiceItemId[$it->id] ?? 0);
				return max(0, (int) $it->quantity - $shipped);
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
			->where('address_type', 'SHIPPING')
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
			if (!is_numeric($qty) || (int) $qty < 0) {
				throw ValidationException::withMessages([
					'ship' => 'Le quantità da spedire devono essere numeriche e >= 0.'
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
		$invoice = Invoice::with('customer', 'items.product')->findOrFail($id);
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

		$invoiceYear = $invoice->invoice_date ? \Carbon\Carbon::parse($invoice->invoice_date)->year : now()->year;

		$seqs = Invoice::whereYear('invoice_date', $invoiceYear)
			->where('id', '!=', $invoice->id)
			->pluck('invoice_number')
			->filter()
			->map(function ($num) {
				$pos = strrpos($num, '-');
				return $pos !== false ? (int) substr($num, $pos + 1) : 0;
			})->toArray();

		$seq = 1;
		while (in_array($seq, $seqs, true)) {
			$seq++;
		}

		$year = $invoiceYear;
		$nextInvoiceNumber = sprintf('FAT%d-%06d', $year, $seq);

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

		return view('invoices.edit', compact('invoice', 'customers', 'products', 'productCatalog', 'nextInvoiceNumber', 'invoiceSeqs'));
	}

	public function update(Request $request, string $id)
	{
		$request->validate([
			'customer_name' => 'required|string|max:255|exists:customers,company_name',
			'shipping_address_id' => 'nullable|integer|exists:addresses,address_id',
			'invoice_date' => 'required|date',
			'total' => 'required|numeric|min:0',
			'status' => 'required|string|max:255',
			'items' => 'array',
			'items.*.product_id' => 'required|integer|exists:products,id',
			'items.*.description' => 'nullable|string|max:1000',
			'items.*.sku' => 'nullable|string|max:255',
			'items.*.barcode' => 'nullable|string|max:255',
			'items.*.quantity' => 'required|integer|min:1',
			'items.*.price' => 'required|numeric|min:0',
			'items.*.vat_rate' => 'nullable|numeric|min:0',
			'items.*.subtotal' => 'required|numeric|min:0',
		]);

		$customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

		$shippingAddressId = $request->filled('shipping_address_id')
			? (int) $request->input('shipping_address_id')
			: null;

		if (!is_null($shippingAddressId)) {
			$ok = Address::query()
				->where('address_id', $shippingAddressId)
				->where('customer_id', $customer->id)
				->where('address_type', 'SHIPPING')
				->exists();
			if (!$ok) {
				throw ValidationException::withMessages([
					'shipping_address_id' => 'Indirizzo di spedizione non valido per il cliente selezionato.',
				]);
			}
		}

		$invoice = Invoice::findOrFail($id);
		$invoice->update([
			'customer_id' => $customer->id,
			'shipping_address_id' => $shippingAddressId,
			'invoice_date' => $request->invoice_date,
			'total' => $request->total,
			'status' => $request->status,
			'notes' => $request->notes ?? null,
		]);

		if ($request->filled('invoice_number')) {
			$invoice->invoice_number = $request->invoice_number;
			$invoice->saveQuietly();
		}

		$invoice->items()->delete();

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
				unset($itemData['product_name']);
				$invoice->items()->create($itemData);
			}
		}

		$warnings = (new ProductSerialInvoiceLinker())->syncForInvoice($invoice);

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
		$invoice->delete();

		return redirect()->route('invoices.index')->with('success', 'Fattura eliminata con successo.');
	}

	public function pdf(string $id)
	{
		$invoice = Invoice::with('customer', 'shippingAddress', 'items.product')->findOrFail($id);

		$companyData = $this->companyService->getCompanyDataForPdf();

		$pdf = PDF::loadView('invoices.pdf', compact('invoice', 'companyData'))
			->setOption('enable_php', true)
			->setPaper('a4', 'portrait');

		$filename = 'invoice_' . ($invoice->invoice_number ?: $invoice->id) . '.pdf';
		return $pdf->stream($filename);
	}

	public function generateXml(string $id)
	{
		$invoice = Invoice::with('customer', 'items.product')->findOrFail($id);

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

		$idTrasmittente = $company->sdi_code ? preg_replace('/[^A-Za-z0-9]/', '', (string) $company->sdi_code) : null;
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
		if (empty($idTrasmittente)) $companyMissing[] = 'Codice SDI (IdTrasmittente)';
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

		// Build root with optional SistemaEmittente
		$xmlVersione = config('fatturapa.xml.versione', 'FPR12');
		$sistema = (string) config('fatturapa.xml.sistema_emittente', '');
		$rootAttrs = $sistema
			? ' versione="'.$xmlVersione.'" SistemaEmittente="'.$sistema.'"'
			: ' versione="'.$xmlVersione.'"';
		$rootXml = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<FatturaElettronica'. $rootAttrs .' xmlns="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2" xmlns:ds="http://www.w3.org/2000/09/xmldsig#"></FatturaElettronica>';
		$xml = new \SimpleXMLElement($rootXml);

		// Header
		$header = $xml->addChild('FatturaElettronicaHeader');
		// add xmlns="" on header as requested by SdI validator
		$header->addAttribute('xmlns', '');
		$datiTrasmissione = $header->addChild('DatiTrasmissione');
		$idTrasm = $datiTrasmissione->addChild('IdTrasmittente');
		$idTrasm->addChild('IdPaese', 'IT');
		$idTrasm->addChild('IdCodice', $idTrasmittente);
		$datiTrasmissione->addChild('ProgressivoInvio', (string) config('fatturapa.xml.progressivo_invio', '00001'));
		$datiTrasmissione->addChild('FormatoTrasmissione', $xmlVersione);
		// CodiceDestinatario: use customer's sdi if provided or default config
		$datiTrasmissione->addChild('CodiceDestinatario', $codiceDestinatario);
		// ContattiTrasmittente (email) if available
		if ($company && $company->email) {
			$ct = $datiTrasmissione->addChild('ContattiTrasmittente');
			$ct->addChild('Email', $company->email);
		}

		// CedentePrestatore (our company)
		$cedente = $header->addChild('CedentePrestatore');
		$datiAnagrafici = $cedente->addChild('DatiAnagrafici');
		// use seller VAT (sanitized) as IdCodice
		$idFisc = $datiAnagrafici->addChild('IdFiscaleIVA');
		$idFisc->addChild('IdPaese', 'IT');
		if ($sellerVat) {
			$idFisc->addChild('IdCodice', $sellerVat);
		}
		$anagrafica = $datiAnagrafici->addChild('Anagrafica');
		$anagrafica->addChild('Denominazione', $company->company_name ?? '');
		// Cedente contatti
		if ($company && $company->email) {
			$cont = $cedente->addChild('Contatti');
			$cont->addChild('Email', $company->email);
			if ($company->phone) $cont->addChild('Telefono', $company->phone);
		}

		$sede = $cedente->addChild('Sede');
		if (!empty($sellerAddressLine)) $sede->addChild('Indirizzo', $sellerAddressLine);
		if (!empty($sellerCap)) $sede->addChild('CAP', $sellerCap);
		if (!empty($sellerCity)) $sede->addChild('Comune', $sellerCity);
		if (!empty($sellerProvince)) $sede->addChild('Provincia', $sellerProvince);
		if (!empty($sellerCountry)) $sede->addChild('Nazione', $sellerCountry);

		// CessionarioCommittente (customer) - read from Customer addresses
		$cessionario = $header->addChild('CessionarioCommittente');
		$datiAn = $cessionario->addChild('DatiAnagrafici');
		$customer = $invoice->customer;
		$customerAddress = null;
		if ($customer) {
			$customerAddress = $customer->addresses()->where('is_default', true)->first() ?? $customer->addresses()->first();
		}
		// sanitize and use VAT or tax code
		$customerVat = $sanitizeVat(optional($customer)->vat_number ?? null);
		if ($customer && $customerVat) {
			$idF = $datiAn->addChild('IdFiscaleIVA');
			$idF->addChild('IdPaese', 'IT');
			$idF->addChild('IdCodice', $customerVat);
		} elseif ($customer && !empty($customer->tax_code)) {
			$datiAn->addChild('CodiceFiscale', $customer->tax_code);
		}
		$an = $datiAn->addChild('Anagrafica');
		$an->addChild('Denominazione', optional($customer)->company_name ?? '');
		$sedeC = $cessionario->addChild('Sede');
		$customerStreet = $customerAddress ? trim(($customerAddress->street ?? '') . ' ' . ($customerAddress->street_number ?? '')) : '';
		$customerCap = $customerAddress ? ($customerAddress->zip_code ?? $customerAddress->postal_code ?? '') : '';
		$customerCity = $customerAddress ? ($customerAddress->city ?? '') : '';
		$customerProvince = $customerAddress ? ($customerAddress->province ?? '') : '';
		$customerCountry = $customerAddress ? ($customerAddress->country_code ?? 'IT') : 'IT';
		if (!empty($customerStreet)) $sedeC->addChild('Indirizzo', $customerStreet);
		if (!empty($customerCap)) $sedeC->addChild('CAP', $customerCap);
		if (!empty($customerCity)) $sedeC->addChild('Comune', $customerCity);
		if (!empty($customerProvince)) $sedeC->addChild('Provincia', $customerProvince);
		if (!empty($customerCountry)) $sedeC->addChild('Nazione', $customerCountry);

		// Body
		$body = $xml->addChild('FatturaElettronicaBody');
		// add xmlns="" on body as requested by SdI validator
		$body->addAttribute('xmlns', '');
		$datiGenerali = $body->addChild('DatiGenerali');
		$datiDoc = $datiGenerali->addChild('DatiGeneraliDocumento');
		$datiDoc->addChild('TipoDocumento', 'TD01');
		$datiDoc->addChild('Divisa', 'EUR');
		$datiDoc->addChild('Data', $invoice->invoice_date ? $invoice->invoice_date->format('Y-m-d') : now()->format('Y-m-d'));
		$datiDoc->addChild('Numero', $invoice->invoice_number ?: (string) $invoice->id);

		$datiBeni = $body->addChild('DatiBeniServizi');

		$ivaSummary = [];
		$sumImponibile = 0.0;
		$sumImposta = 0.0;
		foreach ($invoice->items as $item) {
			$line = $datiBeni->addChild('DettaglioLinee');
			$line->addChild('Descrizione', $item->product_name ?? optional($item->product)->name ?? '');
			$qta = is_numeric($item->quantity) ? $item->quantity : 0;
			$line->addChild('Quantita', number_format($qta, 2, '.', ''));
			$line->addChild('PrezzoUnitario', number_format($item->price, 2, '.', ''));
			$line->addChild('PrezzoTotale', number_format($item->subtotal, 2, '.', ''));
			$aliquota = $item->vat_rate ?? optional($item->product)->vat_rate ?? 22.0;
			$aliquotaFmt = number_format($aliquota, 2, '.', '');
			$line->addChild('AliquotaIVA', $aliquotaFmt);
			if (floatval($aliquota) == 0.0) {
				// if IVA is zero, include Natura (configurable default)
				$line->addChild('Natura', config('fatturapa.xml.natura_when_zero', 'N2'));
			}

			$taxKey = $aliquotaFmt;
			$imponibile = floatval($item->subtotal);
			$imposta = round($imponibile * ($aliquota / 100), 2);
			$sumImponibile += $imponibile;
			$sumImposta += $imposta;
			if (!isset($ivaSummary[$taxKey])) {
				$ivaSummary[$taxKey] = ['imponibile' => 0.0, 'imposta' => 0.0];
			}
			$ivaSummary[$taxKey]['imponibile'] += $imponibile;
			$ivaSummary[$taxKey]['imposta'] += $imposta;
		}

		// Riepilogo IVA
		foreach ($ivaSummary as $aliquota => $vals) {
			$ri = $datiBeni->addChild('DatiRiepilogo');
			$ri->addChild('AliquotaIVA', $aliquota);
			if (floatval($aliquota) == 0.0) {
				$ri->addChild('Natura', config('fatturapa.xml.natura_when_zero', 'N2'));
			}
			$ri->addChild('ImponibileImporto', number_format($vals['imponibile'], 2, '.', ''));
			$ri->addChild('Imposta', number_format($vals['imposta'], 2, '.', ''));
		}

		// Ensure total matches sum of imponibile + imposta
		$calculatedTotal = round($sumImponibile + $sumImposta, 2);
		$datiDoc->addChild('ImportoTotaleDocumento', number_format($calculatedTotal, 2, '.', ''));

		$xmlString = $xml->asXML();

		$filename = 'fattura_' . ($invoice->invoice_number ?: $invoice->id) . '.xml';
		return response($xmlString, 200, [
			'Content-Type' => 'application/xml',
			'Content-Disposition' => 'attachment; filename="'.$filename.'"',
		]);
	}

	/**
	 * Validate invoice and related data before XML generation.
	 * Returns an array of error messages (empty if ok).
	 */
	private function validateFatturaData(Invoice $invoice, $company = null, array $context = []): array
	{
		$errors = [];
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
			}
		}

		return $errors;
	}
}
