<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerSubscription;
use App\Models\Subscription;
use App\Services\CustomerSubscriptionInvoicingService;
use App\Services\CustomerSubscriptionRenewalService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function store(Request $request, CustomerSubscriptionRenewalService $renewalService)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'subscription_id' => ['required', 'integer', 'exists:subscriptions,id'],
            'start_date' => ['required', 'date'],
            'monthly_hours' => ['nullable', 'integer', 'min:0'],
            'remaining_minutes' => ['nullable', 'integer'],
            'negative_minutes_limit' => ['nullable', 'integer'],
            'extra_billing_mode' => ['nullable', Rule::in(['invoice_immediate', 'defer_to_next_subscription'])],
            'expiration_policy' => ['nullable', Rule::in(['expire', 'rollover'])],
            'status' => ['nullable', Rule::in(['active', 'expired', 'suspended'])],
        ]);

        $plan = Subscription::findOrFail($validated['subscription_id']);

        $startDate = Carbon::parse($validated['start_date'])->startOfDay();

        $previous = CustomerSubscription::query()
            ->where('customer_id', (int) $validated['customer_id'])
            ->orderByDesc('end_date')
            ->first();

        $customerSubscription = DB::transaction(function () use ($renewalService, $validated, $plan, $startDate, $previous) {
            $next = $renewalService->buildNewAssignment([
                'customer_id' => (int) $validated['customer_id'],
                'subscription_id' => (int) $validated['subscription_id'],
                'start_date' => $startDate,
                'monthly_hours' => (int) ($validated['monthly_hours'] ?? $plan->monthly_hours),
                'remaining_minutes' => isset($validated['remaining_minutes']) ? (int) $validated['remaining_minutes'] : null,
                'negative_minutes_limit' => (int) ($validated['negative_minutes_limit'] ?? -120),
                'extra_billing_mode' => (string) ($validated['extra_billing_mode'] ?? 'invoice_immediate'),
                'expiration_policy' => (string) ($validated['expiration_policy'] ?? 'expire'),
                'status' => (string) ($validated['status'] ?? 'active'),
            ], $plan);

            $next->save();

            if ($previous && $previous->id !== $next->id) {
                if ($previous->end_date && $startDate->greaterThan(Carbon::parse($previous->end_date))) {
                    $renewalService->applyRenewal($previous, $next);
                }
            }

            return $next;
        });

        // Use non-absolute URL generation to support subdirectory deployments.
        $redirectTo = route('customer-subscriptions.index', ['customer_id' => $customerSubscription->customer_id], false);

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
            'extra_billing_mode' => ['required', Rule::in(['invoice_immediate', 'defer_to_next_subscription'])],
            'expiration_policy' => ['required', Rule::in(['expire', 'rollover'])],
            'status' => ['required', Rule::in(['active', 'expired', 'suspended'])],
        ]);

        $customerSubscription->update($validated);

        $redirectTo = route('customer-subscriptions.index', ['customer_id' => $customerSubscription->customer_id], false);

        return redirect()->to($redirectTo)
            ->with('success', 'Abbonamento cliente aggiornato con successo.');
    }

    public function destroy(CustomerSubscription $customerSubscription)
    {
        $customerSubscription->delete();

        $redirectTo = route('customer-subscriptions.index', [], false);

        return redirect()->to($redirectTo)->with('success', 'Abbonamento cliente dichiarato eliminato.');
    }
}
