<?php

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use App\Models\ReceivedInvoice;
use App\Models\Subject;
use App\Support\ItalianTaxId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request): View
    {
        $perPage = (int) ($request->input('per_page') ?: 10);
        $perPage = in_array($perPage, [5, 10, 25, 50], true) ? $perPage : 10;

        $trashed = (bool) $request->boolean('trashed');
        $search = trim((string) $request->input('search', ''));
        $role = (string) $request->input('role', 'all');
        $sort = (string) $request->input('sort', 'id');
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';
        $allowedSorts = ['id', 'company_name', 'roles', 'vat_number', 'email', 'phone', 'status', 'created_at'];

        $query = Subject::query();
        if ($trashed) {
            $query->onlyTrashed();
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%")
                    ->orWhere('vat_number', 'like', "%{$search}%")
                    ->orWhere('tax_code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('pec', 'like', "%{$search}%")
                    ->orWhere('sdi_code', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($role === 'customer') {
            $query->where('is_customer', true);
        } elseif ($role === 'supplier') {
            $query->where('is_supplier', true);
        }

        if (in_array($sort, $allowedSorts, true)) {
            if ($sort === 'roles') {
                $query->orderBy('is_customer', $direction)
                    ->orderBy('is_supplier', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }
        } else {
            $query->orderByDesc('id');
        }

        $subjects = $query->paginate($perPage)->appends($request->query());

        return view('subjects.index', compact('subjects', 'trashed', 'role'));
    }

    public function create(Request $request): View
    {
        $role = (string) $request->query('role', 'all');
        $paymentMethods = PaymentMethod::query()->where('is_active', true)->orderBy('name')->get();

        return view('subjects.create', compact('role', 'paymentMethods'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'vat_number' => ItalianTaxId::normalizeVat($request->input('vat_number')),
            'tax_code' => ItalianTaxId::normalizeTaxCode($request->input('tax_code')),
            'pec' => filled($request->input('pec')) ? strtolower(trim((string) $request->input('pec'))) : null,
            'sdi_code' => filled($request->input('sdi_code')) ? strtoupper(trim((string) $request->input('sdi_code'))) : null,
        ]);

        $validated = $request->validate([
            'customer_code' => ['nullable', 'string', 'max:20', 'unique:subjects,customer_code'],
            'company_name' => ['required', 'string', 'max:150'],
            'vat_number' => ['nullable', 'string', 'max:20', 'regex:/^\d{11}$/'],
            'tax_code' => ['nullable', 'string', 'max:16'],
            'pec' => ['nullable', 'email', 'max:100'],
            'sdi_code' => ['nullable', 'string', 'size:7', 'regex:/^[A-Z0-9]{7}$/'],
            'customer_type' => ['nullable', 'in:COMPANY,FREELANCE,PRIVATE'],
            'status' => ['required', 'in:ACTIVE,INACTIVE,SUSPENDED'],
            'is_third_party_principal' => ['nullable', 'boolean'],
            'payment_terms' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'currency_code' => ['nullable', 'string', 'max:3'],
            'address' => ['nullable', 'string'],
            'email' => ['nullable', 'email', 'max:100', 'unique:subjects,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'dichiarazione_intento_protocollo' => ['nullable', 'string', 'max:50', 'required_with:dichiarazione_intento_data'],
            'dichiarazione_intento_data' => ['nullable', 'date', 'required_with:dichiarazione_intento_protocollo'],
            'notes' => ['nullable', 'string'],
            'is_customer' => ['nullable', 'boolean'],
            'is_supplier' => ['nullable', 'boolean'],
        ]);

        $validated['is_customer'] = $request->boolean('is_customer');
        $validated['is_supplier'] = $request->boolean('is_supplier');
        $validated['is_third_party_principal'] = $request->boolean('is_third_party_principal');
        $validated['customer_code'] = null;

        if (!$validated['is_customer'] && !$validated['is_supplier']) {
            return back()->withErrors(['is_customer' => 'Seleziona almeno un ruolo tra Cliente e Fornitore.'])->withInput();
        }

        if (!$validated['is_customer']) {
            $validated['customer_code'] = null;
            $validated['customer_type'] = null;
            $validated['credit_limit'] = $validated['credit_limit'] ?? 0;
        }

        $subject = Subject::create($validated);

        return redirect()->route('subjects.show', $subject)->with('success', 'Soggetto creato con successo.');
    }

    public function show(Subject $subject): View
    {
        $subject->load(['addresses', 'contacts', 'paymentMethod']);

        $lastReceivedInvoices = collect();
        if ((bool) $subject->is_supplier) {
            $lastReceivedInvoices = ReceivedInvoice::query()
                ->where('supplier_id', $subject->id)
                ->latest('invoice_date')
                ->limit(20)
                ->get(['id', 'invoice_number', 'invoice_date', 'total', 'status']);
        }

        return view('subjects.show', compact('subject', 'lastReceivedInvoices'));
    }

    public function edit(Subject $subject): View
    {
        $paymentMethods = PaymentMethod::query()->where('is_active', true)->orderBy('name')->get();

        return view('subjects.edit', compact('subject', 'paymentMethods'));
    }

    public function update(Request $request, Subject $subject): RedirectResponse
    {
        $request->merge([
            'vat_number' => ItalianTaxId::normalizeVat($request->input('vat_number')),
            'tax_code' => ItalianTaxId::normalizeTaxCode($request->input('tax_code')),
            'pec' => filled($request->input('pec')) ? strtolower(trim((string) $request->input('pec'))) : null,
            'sdi_code' => filled($request->input('sdi_code')) ? strtoupper(trim((string) $request->input('sdi_code'))) : null,
        ]);

        $emailUnique = 'unique:subjects,email';
        if ($subject->id) {
            $emailUnique .= ',' . $subject->id;
        }

        $codeUnique = 'unique:subjects,customer_code';
        if ($subject->id) {
            $codeUnique .= ',' . $subject->id;
        }

        $validated = $request->validate([
            'customer_code' => ['nullable', 'string', 'max:20', $codeUnique],
            'company_name' => ['required', 'string', 'max:150'],
            'vat_number' => ['nullable', 'string', 'max:20', 'regex:/^\d{11}$/'],
            'tax_code' => ['nullable', 'string', 'max:16'],
            'pec' => ['nullable', 'email', 'max:100'],
            'sdi_code' => ['nullable', 'string', 'size:7', 'regex:/^[A-Z0-9]{7}$/'],
            'customer_type' => ['nullable', 'in:COMPANY,FREELANCE,PRIVATE'],
            'status' => ['required', 'in:ACTIVE,INACTIVE,SUSPENDED'],
            'is_third_party_principal' => ['nullable', 'boolean'],
            'payment_terms' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'currency_code' => ['nullable', 'string', 'max:3'],
            'address' => ['nullable', 'string'],
            'email' => ['nullable', 'email', 'max:100', $emailUnique],
            'phone' => ['nullable', 'string', 'max:20'],
            'dichiarazione_intento_protocollo' => ['nullable', 'string', 'max:50', 'required_with:dichiarazione_intento_data'],
            'dichiarazione_intento_data' => ['nullable', 'date', 'required_with:dichiarazione_intento_protocollo'],
            'notes' => ['nullable', 'string'],
            'is_customer' => ['nullable', 'boolean'],
            'is_supplier' => ['nullable', 'boolean'],
        ]);

        $validated['is_customer'] = $request->boolean('is_customer');
        $validated['is_supplier'] = $request->boolean('is_supplier');
        $validated['is_third_party_principal'] = $request->boolean('is_third_party_principal');
        $validated['customer_code'] = null;

        if (!$validated['is_customer'] && !$validated['is_supplier']) {
            return back()->withErrors(['is_customer' => 'Seleziona almeno un ruolo tra Cliente e Fornitore.'])->withInput();
        }

        if (!$validated['is_customer']) {
            $validated['customer_code'] = null;
            $validated['customer_type'] = null;
            $validated['credit_limit'] = $validated['credit_limit'] ?? 0;
        }

        $subject->update($validated);

        return redirect()->route('subjects.show', $subject)->with('success', 'Soggetto aggiornato con successo.');
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        $subject->delete();

        return redirect()->route('subjects.index')->with('success', 'Soggetto eliminato con successo.');
    }

    public function restore(int $subject): RedirectResponse
    {
        $model = Subject::withTrashed()->findOrFail($subject);
        $model->restore();

        return redirect()->route('subjects.index')->with('success', 'Soggetto ripristinato con successo.');
    }
}
