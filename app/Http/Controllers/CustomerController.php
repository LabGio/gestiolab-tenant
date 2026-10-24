<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Services\SubjectDataService;
use Illuminate\Http\Request;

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
    public function store(Request $request, SubjectDataService $subjects)
    {
        $data = $subjects->validate($request, 'customer');
        $subjects->save($data, 'customer');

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
            ->with(['subscription.subscription', 'workOrder.timeEntries'])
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
    public function update(Request $request, string $id, SubjectDataService $subjects)
    {
        $customer = Customer::findOrFail($id);
        $data = $subjects->validate($request, 'customer', $customer);
        $subjects->save($data, 'customer', $customer);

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
