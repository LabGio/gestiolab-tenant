<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerSubscription;
use App\Models\Subscription;
use App\Services\CustomerSubscriptionInvoicingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class CustomerSubscriptionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $perPage = request('per_page', 10);
        $customerId = request('customer_id');

        $query = CustomerSubscription::query()->with(['customer', 'subscription']);

        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        $customerSubscriptions = $query
            ->orderByDesc('id')
            ->paginate($perPage)
            ->appends(request()->query());

        $customers = Customer::query()->orderBy('company_name')->get();

        return view('customer_subscriptions.index', compact('customerSubscriptions', 'customers', 'customerId'));
    }

    public function create(Request $request)
    {
        $customers = Customer::query()->orderBy('company_name')->get();
        $subscriptions = Subscription::query()->where('is_active', true)->orderBy('name')->get();

        $prefillCustomerId = $request->query('customer_id');

        return view('customer_subscriptions.create', compact('customers', 'subscriptions', 'prefillCustomerId'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'subscription_id' => ['required', 'integer', 'exists:subscriptions,id'],
            'start_date' => ['required', 'date'],
            'monthly_hours' => ['nullable', 'integer', 'min:0'],
            'remaining_minutes' => ['nullable', 'integer'],
            'negative_minutes_limit' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'expired', 'suspended'])],
        ]);

        $plan = Subscription::findOrFail($validated['subscription_id']);

        $startDate = Carbon::parse($validated['start_date'])->startOfDay();
        $endDate = (clone $startDate)->addMonths($plan->duration_months)->subDay();

        $monthlyHours = (int) ($validated['monthly_hours'] ?? $plan->monthly_hours);

        $remainingMinutes = $validated['remaining_minutes'] ?? ($monthlyHours * 60);

        $customerSubscription = CustomerSubscription::create([
            'customer_id' => $validated['customer_id'],
            'subscription_id' => $validated['subscription_id'],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'monthly_hours' => $monthlyHours,
            'remaining_minutes' => (int) $remainingMinutes,
            'negative_minutes_limit' => (int) ($validated['negative_minutes_limit'] ?? -120),
            'status' => $validated['status'] ?? 'active',
        ]);

        $redirectTo = route('customer-subscriptions.index', ['customer_id' => $customerSubscription->customer_id]);

        if (app()->environment('local')) {
            Log::info('CustomerSubscription created', [
                'customer_subscription_id' => $customerSubscription->id,
                'customer_id' => $customerSubscription->customer_id,
                'subscription_id' => $customerSubscription->subscription_id,
                'redirect_to' => $redirectTo,
                'request_url' => $request->fullUrl(),
                'request_host' => $request->getHost(),
            ]);
        }

        return redirect()->to($redirectTo)->with('success', 'Abbonamento cliente creato con successo.');
    }

    public function show(CustomerSubscription $customerSubscription)
    {
        $customerSubscription->load(['customer', 'subscription', 'tickets', 'invoices']);

        return view('customer_subscriptions.show', compact('customerSubscription'));
    }

    public function createInvoice(CustomerSubscription $customerSubscription, CustomerSubscriptionInvoicingService $service)
    {
        try {
            $invoice = $service->createDraftInvoiceForSubscription($customerSubscription);
        } catch (\Throwable $e) {
            if (app()->environment('local')) {
                Log::error('Errore creazione fattura abbonamento', [
                    'customer_subscription_id' => $customerSubscription->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return redirect()->back()->with('error', 'Errore durante la creazione della fattura: ' . $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Fattura (bozza) quota abbonamento pronta.');
    }

    public function edit(CustomerSubscription $customerSubscription)
    {
        $customerSubscription->load(['customer', 'subscription']);
        $customers = Customer::query()->orderBy('company_name')->get();
        $subscriptions = Subscription::query()->orderBy('name')->get();

        return view('customer_subscriptions.edit', compact('customerSubscription', 'customers', 'subscriptions'));
    }

    public function update(Request $request, CustomerSubscription $customerSubscription)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'subscription_id' => ['required', 'integer', 'exists:subscriptions,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'monthly_hours' => ['required', 'integer', 'min:0'],
            'remaining_minutes' => ['required', 'integer'],
            'negative_minutes_limit' => ['required', 'integer'],
            'status' => ['required', Rule::in(['active', 'expired', 'suspended'])],
        ]);

        $customerSubscription->update($validated);

        return redirect()->route('customer-subscriptions.index', ['customer_id' => $customerSubscription->customer_id])
            ->with('success', 'Abbonamento cliente aggiornato con successo.');
    }

    public function destroy(CustomerSubscription $customerSubscription)
    {
        $customerSubscription->delete();

        return redirect()->route('customer-subscriptions.index')->with('success', 'Abbonamento cliente dichiarato eliminato.');
    }
}
