<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Customer;
use App\Models\Product;
use App\Services\CompanyService;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Support\Facades\Log;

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
		$sort = request('sort', 'id');
		$direction = request('direction', 'asc') === 'desc' ? 'desc' : 'asc';

		$query = Invoice::query();

		if ($search) {
			$query->where(function ($q) use ($search) {
				$q->where('invoice_number', 'like', "%{$search}%")
				  ->orWhere('status', 'like', "%{$search}%")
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

		$invoices = $query->with('customer')->paginate($perPage)->appends(request()->query());

		return view('invoices.index', compact('invoices'));
	}

	public function create()
	{
		$customers = Customer::all();
		$products = Product::all();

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

		return view('invoices.create', compact('customers', 'products', 'nextInvoiceNumber', 'invoiceSeqs'));
	}

	public function store(Request $request)
	{
		$request->validate([
			'customer_name' => 'required|string|max:255|exists:customers,company_name',
			'invoice_date' => 'required|date',
			'total' => 'required|numeric|min:0',
			'status' => 'required|string|max:255',
			'items' => 'array',
			'items.*.product_name' => 'required|string|max:255',
			'items.*.quantity' => 'required|integer|min:1',
			'items.*.price' => 'required|numeric|min:0',
			'items.*.subtotal' => 'required|numeric|min:0',
		]);

		$customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

		$invoice = Invoice::create([
			'customer_id' => $customer->id,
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
				$product = Product::firstOrCreate(
					['name' => $itemData['product_name']],
					[
						'selling_price' => $itemData['price'],
						'vat_rate' => $itemData['vat_rate'] ?? 22.00,
					]
				);
				$itemData['product_id'] = $product->id;
				$itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
				unset($itemData['product_name']);
				$invoice->items()->create($itemData);
			}
		}

		return redirect()->route('invoices.index')->with('success', 'Fattura creata con successo.');
	}

	public function show(string $id)
	{
		$invoice = Invoice::with('customer', 'items.product')->findOrFail($id);
		return view('invoices.show', compact('invoice'));
	}

	public function edit(string $id)
	{
		$invoice = Invoice::with('customer', 'items.product')->findOrFail($id);
		$customers = Customer::all();
		$products = Product::all();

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

		return view('invoices.edit', compact('invoice', 'customers', 'products', 'nextInvoiceNumber', 'invoiceSeqs'));
	}

	public function update(Request $request, string $id)
	{
		$request->validate([
			'customer_name' => 'required|string|max:255|exists:customers,company_name',
			'invoice_date' => 'required|date',
			'total' => 'required|numeric|min:0',
			'status' => 'required|string|max:255',
			'items' => 'array',
			'items.*.product_name' => 'required|string|max:255',
			'items.*.quantity' => 'required|integer|min:1',
			'items.*.price' => 'required|numeric|min:0',
			'items.*.subtotal' => 'required|numeric|min:0',
		]);

		$customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

		$invoice = Invoice::findOrFail($id);
		$invoice->update([
			'customer_id' => $customer->id,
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
				$product = Product::firstOrCreate(
					['name' => $itemData['product_name']],
					[
						'selling_price' => $itemData['price'],
						'vat_rate' => $itemData['vat_rate'] ?? 22.00,
					]
				);
				$itemData['product_id'] = $product->id;
				$itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
				unset($itemData['product_name']);
				$invoice->items()->create($itemData);
			}
		}

		return redirect()->route('invoices.index')->with('success', 'Fattura aggiornata con successo.');
	}

	public function destroy(string $id)
	{
		$invoice = Invoice::findOrFail($id);
		$invoice->delete();

		return redirect()->route('invoices.index')->with('success', 'Fattura eliminata con successo.');
	}

	public function pdf(string $id)
	{
		$invoice = Invoice::with('customer', 'items.product')->findOrFail($id);

		$companyData = $this->companyService->getCompanyDataForPdf();

		$pdf = PDF::loadView('invoices.pdf', compact('invoice', 'companyData'))
			->setPaper('a4', 'portrait');

		$filename = 'invoice_' . ($invoice->invoice_number ?: $invoice->id) . '.pdf';
		return $pdf->stream($filename);
	}
}
