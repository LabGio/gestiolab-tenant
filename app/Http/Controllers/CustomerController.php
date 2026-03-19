<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Support\ItalianTaxId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $perPage = request('per_page', 10);
        $trashed = (bool) request('trashed', false);
        $search = request('search', null);
        $sort = request('sort', 'id');
        $direction = request('direction', 'asc') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['id', 'customer_code', 'company_name', 'email', 'phone', 'vat_number', 'created_at'];

        $query = $trashed ? Customer::onlyTrashed() : Customer::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('company_name', 'like', "%{$search}%")
                  ->orWhere('customer_code', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('vat_number', 'like', "%{$search}%");
            });
        }

        if (in_array($sort, $allowedSorts, true)) {
            $query->orderBy($sort, $direction);
        }

        $customers = $query->paginate($perPage)->appends(request()->query());

        return view('customers.index', compact('customers', 'trashed'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $paymentMethods = PaymentMethod::query()->where('is_active', true)->orderBy('name')->get();

        return view('customers.create', compact('paymentMethods'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->merge([
            'vat_number' => ItalianTaxId::normalizeVat($request->input('vat_number')),
            'tax_code' => ItalianTaxId::normalizeTaxCode($request->input('tax_code')),
        ]);

        $request->validate([
            'customer_code' => 'required|string|max:20|unique:subjects,customer_code',
            'company_name' => 'required|string|max:100',
            'vat_number' => ['nullable', 'string', 'max:20', 'regex:/^\d{11}$/'],
            'tax_code' => 'nullable|string|max:16',
            'customer_type' => 'nullable|in:COMPANY,FREELANCE,PRIVATE',
            'status' => 'nullable|in:ACTIVE,INACTIVE,SUSPENDED',
            'is_third_party_principal' => 'nullable|boolean',
            'payment_terms' => 'nullable|integer',
            'payment_method_id' => 'nullable|exists:payment_methods,id',
            'credit_limit' => 'nullable|numeric',
            'currency_code' => 'nullable|string|max:3',
            'notes' => 'nullable|string',
            'email' => 'required|email|unique:subjects,email',
            'phone' => 'nullable|string|max:20',
        ]);

        $data = $request->only([
            'customer_code','company_name','vat_number','tax_code','customer_type','status','payment_terms','payment_method_id','credit_limit','currency_code','notes','email','phone','created_by','is_third_party_principal'
        ]);
        $data['is_third_party_principal'] = $request->boolean('is_third_party_principal');

        Customer::create($data);

        return redirect()->route('customers.index')->with('success', 'Cliente creato con successo.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $customer = Customer::query()
            ->with(['addresses', 'contacts', 'paymentMethod'])
            ->findOrFail($id);

        $customerSubscriptions = $customer->customerSubscriptions()
            ->with('subscription')
            ->orderByDesc('id')
            ->get();

        $tickets = $customer->tickets()
            ->with('subscription.subscription')
            ->withSum('workLogs as deferred_minutes_sum', 'deferred_minutes')
            ->orderByDesc('id')
            ->get();

        return view('customers.show', compact('customer', 'customerSubscriptions', 'tickets'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $customer = Customer::findOrFail($id);
        $paymentMethods = PaymentMethod::query()->where('is_active', true)->orderBy('name')->get();

        return view('customers.edit', compact('customer', 'paymentMethods'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $customer = Customer::findOrFail($id);

        $request->merge([
            'vat_number' => ItalianTaxId::normalizeVat($request->input('vat_number')),
            'tax_code' => ItalianTaxId::normalizeTaxCode($request->input('tax_code')),
        ]);

        $request->validate([
            'customer_code' => 'required|string|max:20|unique:subjects,customer_code,' . $customer->id,
            'company_name' => 'required|string|max:100',
            'vat_number' => ['nullable', 'string', 'max:20', 'regex:/^\d{11}$/'],
            'tax_code' => 'nullable|string|max:16',
            'customer_type' => 'nullable|in:COMPANY,FREELANCE,PRIVATE',
            'status' => 'nullable|in:ACTIVE,INACTIVE,SUSPENDED',
            'is_third_party_principal' => 'nullable|boolean',
            'payment_terms' => 'nullable|integer',
            'payment_method_id' => 'nullable|exists:payment_methods,id',
            'credit_limit' => 'nullable|numeric',
            'currency_code' => 'nullable|string|max:3',
            'notes' => 'nullable|string',
            'email' => 'required|email|unique:subjects,email,' . $customer->id,
            'phone' => 'nullable|string|max:20',
        ]);

        $data = $request->only([
            'customer_code','company_name','vat_number','tax_code','customer_type','status','payment_terms','payment_method_id','credit_limit','currency_code','notes','email','phone','created_by','is_third_party_principal'
        ]);
        $data['is_third_party_principal'] = $request->boolean('is_third_party_principal');

        $customer->update($data);

        return redirect()->route('customers.index')->with('success', 'Cliente aggiornato con successo.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $customer = Customer::findOrFail($id);
        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Cliente eliminato con successo.');
    }

    /**
     * Restore the specified resource from soft delete.
     */
    public function restore(string $id)
    {
        $customer = Customer::withTrashed()->findOrFail($id);
        $customer->restore();

        return redirect()->route('customers.index')->with('success', 'Cliente ripristinato con successo.');
    }
}
