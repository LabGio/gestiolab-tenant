<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ProcessingType;
use App\Models\Product;
use App\Models\ThirdPartyPriceList;
use App\Services\ContoTerziService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ThirdPartyPriceListController extends Controller
{
    public function index(Request $request): View
    {
        $query = ThirdPartyPriceList::query()->with(['principalCustomer', 'product', 'processingType']);

        if ($request->filled('principal_customer_id')) {
            $query->where('principal_customer_id', (int) $request->principal_customer_id);
        }

        if ($request->filled('product_id')) {
            $query->where('product_id', (int) $request->product_id);
        }

        if ($request->filled('processing_type_id')) {
            $query->where('processing_type_id', (int) $request->processing_type_id);
        }

        $priceLists = $query->orderByDesc('id')->paginate(20)->appends($request->query());

        $principals = Customer::query()
            ->where('is_third_party_principal', true)
            ->orderBy('company_name')
            ->get();
        $products = Product::query()->orderBy('name')->get();
        $processingTypes = ProcessingType::query()->where('is_active', true)->orderBy('name')->get();

        return view('third-party-price-lists.index', compact('priceLists', 'principals', 'products', 'processingTypes'));
    }

    public function create(): View
    {
        $principals = Customer::query()->where('is_third_party_principal', true)->orderBy('company_name')->get();
        $products = Product::query()->orderBy('name')->get();
        $processingTypes = ProcessingType::query()->where('is_active', true)->orderBy('name')->get();

        return view('third-party-price-lists.create', compact('principals', 'products', 'processingTypes'));
    }

    public function store(Request $request, ContoTerziService $service): RedirectResponse
    {
        $data = $request->validate([
            'principal_customer_id' => 'required|integer|exists:customers,id',
            'product_id' => 'required|integer|exists:products,id',
            'processing_type_id' => 'nullable|integer|exists:processing_types,id',
            'unit_price' => 'required|numeric|min:0',
            'currency' => 'nullable|string|max:3',
            'valid_from' => 'nullable|date',
            'valid_to' => 'nullable|date|after_or_equal:valid_from',
            'notes' => 'nullable|string',
        ]);

        $service->aggiornaListino(
            (int) $data['principal_customer_id'],
            (int) $data['product_id'],
            isset($data['processing_type_id']) ? (int) $data['processing_type_id'] : null,
            (float) $data['unit_price'],
            $data['valid_from'] ?? null,
            $data['valid_to'] ?? null,
            $data['currency'] ?? 'EUR',
            $data['notes'] ?? null
        );

        return redirect()->route('third-party-price-lists.index')->with('success', 'Listino conto terzi salvato.');
    }

    public function edit(ThirdPartyPriceList $thirdPartyPriceList): View
    {
        $principals = Customer::query()->where('is_third_party_principal', true)->orderBy('company_name')->get();
        $products = Product::query()->orderBy('name')->get();
        $processingTypes = ProcessingType::query()->where('is_active', true)->orderBy('name')->get();

        return view('third-party-price-lists.edit', compact('thirdPartyPriceList', 'principals', 'products', 'processingTypes'));
    }

    public function update(Request $request, ThirdPartyPriceList $thirdPartyPriceList): RedirectResponse
    {
        $data = $request->validate([
            'principal_customer_id' => 'required|integer|exists:customers,id',
            'product_id' => 'required|integer|exists:products,id',
            'processing_type_id' => 'nullable|integer|exists:processing_types,id',
            'unit_price' => 'required|numeric|min:0',
            'currency' => 'nullable|string|max:3',
            'valid_from' => 'nullable|date',
            'valid_to' => 'nullable|date|after_or_equal:valid_from',
            'notes' => 'nullable|string',
        ]);

        if (!empty($data['processing_type_id'])) {
            $data['processing_type'] = ProcessingType::query()->where('id', (int) $data['processing_type_id'])->value('name');
        } else {
            $data['processing_type'] = null;
        }

        $thirdPartyPriceList->update($data);

        return redirect()->route('third-party-price-lists.index')->with('success', 'Listino conto terzi aggiornato.');
    }

    public function destroy(ThirdPartyPriceList $thirdPartyPriceList): RedirectResponse
    {
        $thirdPartyPriceList->delete();

        return redirect()->route('third-party-price-lists.index')->with('success', 'Listino conto terzi eliminato.');
    }

    public function exportCsv(Request $request)
    {
        $query = ThirdPartyPriceList::query()->with(['principalCustomer', 'product', 'processingType']);
        if ($request->filled('principal_customer_id')) {
            $query->where('principal_customer_id', (int) $request->principal_customer_id);
        }
        if ($request->filled('product_id')) {
            $query->where('product_id', (int) $request->product_id);
        }
        if ($request->filled('processing_type_id')) {
            $query->where('processing_type_id', (int) $request->processing_type_id);
        }

        $rows = $query->orderBy('principal_customer_id')->orderBy('product_id')->get();

        $filename = 'third_party_price_lists_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['principal_customer_id', 'principal_customer', 'product_id', 'product', 'processing_type_id', 'processing_type', 'unit_price', 'currency', 'valid_from', 'valid_to', 'notes']);
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->principal_customer_id,
                    $row->principalCustomer?->company_name,
                    $row->product_id,
                    $row->product?->name,
                    $row->processing_type_id,
                    $row->processingType?->name ?? $row->processing_type,
                    $row->unit_price,
                    $row->currency,
                    optional($row->valid_from)->format('Y-m-d'),
                    optional($row->valid_to)->format('Y-m-d'),
                    $row->notes,
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function importCsv(Request $request, ContoTerziService $service): RedirectResponse
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt',
        ]);

        $file = fopen($request->file('csv_file')->getRealPath(), 'r');
        if (!$file) {
            return back()->with('error', 'Impossibile leggere il file CSV.');
        }

        $header = fgetcsv($file);
        $columns = array_flip(array_map(fn ($v) => trim((string) $v), $header ?: []));

        while (($line = fgetcsv($file)) !== false) {
            $principalId = (int) ($line[$columns['principal_customer_id'] ?? -1] ?? 0);
            $productId = (int) ($line[$columns['product_id'] ?? -1] ?? 0);
            $processingTypeId = (int) ($line[$columns['processing_type_id'] ?? -1] ?? 0);
            $price = (float) ($line[$columns['unit_price'] ?? -1] ?? 0);

            if ($principalId <= 0 || $productId <= 0) {
                continue;
            }

            $service->aggiornaListino(
                $principalId,
                $productId,
                $processingTypeId > 0 ? $processingTypeId : null,
                $price,
                ($line[$columns['valid_from'] ?? -1] ?? null) ?: null,
                ($line[$columns['valid_to'] ?? -1] ?? null) ?: null,
                ($line[$columns['currency'] ?? -1] ?? null) ?: 'EUR',
                ($line[$columns['notes'] ?? -1] ?? null) ?: null
            );
        }

        fclose($file);

        return redirect()->route('third-party-price-lists.index')->with('success', 'Import CSV completato.');
    }
}
