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
            'customer_id' => ['required', 'integer', 'exists:subjects,id'],
            'subscription_id' => ['required', 'integer', 'exists:subscriptions,id'],
            'start_date' => ['required', 'date'],
            'monthly_hours' => ['nullable', 'integer', 'min:0'],
            'remaining_hours' => ['nullable', 'numeric', 'multiple_of:0.5'],
            'negative_minutes_limit' => ['nullable', 'integer'],
            'extra_billing_mode' => ['nullable', Rule::in(['invoice_immediate', 'defer_to_next_subscription'])],
            'expiration_policy' => ['nullable', Rule::in(['expire', 'rollover'])],
            'status' => ['nullable', Rule::in(['active', 'expired', 'suspended'])],
        ]);

        $plan = Subscription::findOrFail($validated['subscription_id']);
    $normalized = $this->normalizeAssignmentData($validated, $plan);

    $startDate = Carbon::parse($validated['start_date'])->startOfDay();

        $previous = CustomerSubscription::query()
            ->where('customer_id', (int) $validated['customer_id'])
            ->orderByDesc('end_date')
            ->first();

        $customerSubscription = DB::transaction(function () use ($renewalService, $normalized, $plan, $startDate, $previous) {
            $next = $renewalService->buildNewAssignment([
                'customer_id' => (int) $normalized['customer_id'],
                'subscription_id' => (int) $normalized['subscription_id'],
                'start_date' => $startDate,
                'monthly_hours' => $normalized['monthly_hours'],
                'remaining_minutes' => $normalized['remaining_minutes'],
                'negative_minutes_limit' => $normalized['negative_minutes_limit'],
                'extra_billing_mode' => $normalized['extra_billing_mode'],
                'expiration_policy' => $normalized['expiration_policy'],
                'status' => $normalized['status'],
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
        $redirectTo = route('customer-subscriptions.index', ['customer_id' => $customerSubscription->customer_id], true);

        if (app()->environment('local')) {
            Log::info('CustomerSubscription created', [
                'customer_subscription_id' => $customerSubscription->id,
                'customer_id' => $customerSubscription->customer_id,
                'subscription_id' => $customerSubscription->subscription_id,
                'redirect_route' => 'customer-subscriptions.index',
                'request_url' => $request->route()?->uri() ?? '[unmatched]',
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
                    'error' => class_basename($e),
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
            'customer_id' => ['required', 'integer', 'exists:subjects,id'],
            'subscription_id' => ['required', 'integer', 'exists:subscriptions,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'monthly_hours' => ['nullable', 'integer', 'min:0'],
            'remaining_hours' => ['nullable', 'numeric', 'multiple_of:0.5'],
            'negative_minutes_limit' => ['nullable', 'integer'],
            'extra_billing_mode' => ['nullable', Rule::in(['invoice_immediate', 'defer_to_next_subscription'])],
            'expiration_policy' => ['nullable', Rule::in(['expire', 'rollover'])],
            'status' => ['required', Rule::in(['active', 'expired', 'suspended'])],
        ]);

        $plan = Subscription::findOrFail($validated['subscription_id']);
        $normalized = $this->normalizeAssignmentData($validated, $plan, true);

        $customerSubscription->update($normalized);

        $redirectTo = route('customer-subscriptions.index', ['customer_id' => $customerSubscription->customer_id], true);

        return redirect()->to($redirectTo)
            ->with('success', 'Abbonamento cliente aggiornato con successo.');
    }

    public function destroy(CustomerSubscription $customerSubscription)
    {
        $customerSubscription->delete();

        $redirectTo = route('customer-subscriptions.index', [], true);

        return redirect()->to($redirectTo)->with('success', 'Abbonamento cliente dichiarato eliminato.');
    }

    private function normalizeAssignmentData(array $validated, Subscription $plan, bool $isUpdate = false): array
    {
        $tracksHours = $plan->isHourly();

        $data = [
            'customer_id' => (int) $validated['customer_id'],
            'subscription_id' => (int) $validated['subscription_id'],
            'start_date' => $validated['start_date'],
            'monthly_hours' => $tracksHours ? (int) ($validated['monthly_hours'] ?? $plan->monthly_hours) : 0,
            'remaining_minutes' => $tracksHours
                ? ((array_key_exists('remaining_hours', $validated) && $validated['remaining_hours'] !== null && $validated['remaining_hours'] !== '')
                    ? (int) round(((float) $validated['remaining_hours']) * 60)
                    : ((array_key_exists('remaining_minutes', $validated) && $validated['remaining_minutes'] !== null && $validated['remaining_minutes'] !== '')
                        ? (int) $validated['remaining_minutes']
                        : null))
                : 0,
            'negative_minutes_limit' => $tracksHours ? (int) ($validated['negative_minutes_limit'] ?? -120) : 0,
            'extra_billing_mode' => $tracksHours
                ? (string) ($validated['extra_billing_mode'] ?? 'invoice_immediate')
                : 'invoice_immediate',
            'expiration_policy' => $tracksHours
                ? (string) ($validated['expiration_policy'] ?? 'expire')
                : 'expire',
            'status' => (string) ($validated['status'] ?? 'active'),
        ];

        if ($tracksHours) {
            if ($data['monthly_hours'] <= 0) {
                return back()->withErrors([
                    'monthly_hours' => 'Per un piano a scalare le ore devono essere maggiori di zero.',
                ])->withInput()->throwResponse();
            }

            if ($isUpdate && $data['remaining_minutes'] === null) {
                return back()->withErrors([
                    'remaining_hours' => 'Per un piano a scalare il residuo ore è obbligatorio.',
                ])->withInput()->throwResponse();
            }

            if ($data['remaining_minutes'] !== null && $data['remaining_minutes'] < $data['negative_minutes_limit']) {
                return back()->withErrors([
                    'remaining_hours' => 'Il residuo ore non può essere inferiore al limite negativo impostato.',
                ])->withInput()->throwResponse();
            }
        }

        if ($isUpdate) {
            $data['end_date'] = $validated['end_date'];
        }

        return $data;
    }
}
