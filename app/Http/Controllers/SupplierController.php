<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Support\ItalianTaxId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $trashed = (bool) $request->boolean('trashed');
        $perPage = (int) ($request->input('per_page') ?: 10);
        $perPage = in_array($perPage, [5, 10, 25, 50], true) ? $perPage : 10;

        $sort = (string) $request->input('sort', '');
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';
        $allowedSorts = ['id', 'company_name', 'vat_number', 'email', 'phone'];

        $query = Supplier::query();
        if ($trashed) {
            $query->onlyTrashed();
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'like', "%{$search}%")
                    ->orWhere('vat_number', 'like', "%{$search}%")
                    ->orWhere('tax_code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (in_array($sort, $allowedSorts, true)) {
            $query->orderBy($sort, $direction);
        } else {
            $query->orderByDesc('id');
        }

        $suppliers = $query
            ->paginate($perPage)
            ->appends($request->query());

        return view('suppliers.index', compact('suppliers', 'trashed'));
    }

    public function create(): View
    {
        return view('suppliers.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);
        $supplier = Supplier::create($data);

        return redirect()
            ->route('suppliers.show', $supplier)
            ->with('success', 'Fornitore creato');
    }

    public function show(Supplier $supplier): View
    {
        $supplier->loadCount('receivedInvoices');

        $lastInvoices = $supplier->receivedInvoices()
            ->latest('invoice_date')
            ->limit(20)
            ->get(['id', 'invoice_number', 'invoice_date', 'total', 'status']);

        return view('suppliers.show', compact('supplier', 'lastInvoices'));
    }

    public function edit(Supplier $supplier): View
    {
        return view('suppliers.edit', compact('supplier'));
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $data = $this->validateData($request, $supplier->id);
        $supplier->update($data);

        return redirect()
            ->route('suppliers.show', $supplier)
            ->with('success', 'Fornitore aggiornato');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $supplier->delete();

        return redirect()
            ->route('suppliers.index')
            ->with('success', 'Fornitore eliminato');
    }

    public function restore(int $supplier): RedirectResponse
    {
        $model = Supplier::withTrashed()->findOrFail($supplier);
        $model->restore();

        return redirect()
            ->route('suppliers.index')
            ->with('success', 'Fornitore ripristinato');
    }

    private function validateData(Request $request, ?int $ignoreId = null): array
    {
        $request->merge([
            'vat_number' => ItalianTaxId::normalizeVat($request->input('vat_number')),
            'tax_code' => ItalianTaxId::normalizeTaxCode($request->input('tax_code')),
        ]);

        $vatUnique = 'unique:suppliers,vat_number';
        if ($ignoreId) {
            $vatUnique .= ',' . $ignoreId;
        }

        return $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'vat_number' => ['nullable', 'string', 'max:20', 'regex:/^\d{11}$/', $vatUnique],
            'tax_code' => ['nullable', 'string', 'max:16'],
            'address' => ['nullable', 'string'],
            'email' => ['nullable', 'email', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'payment_terms' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'status' => ['required', 'in:ACTIVE,INACTIVE'],
            'notes' => ['nullable', 'string'],
        ]);
    }
}
