<?php

namespace App\Http\Controllers;

use App\Support\PolymorphicDeleteConstraint;
use Illuminate\Database\QueryException;
use App\Models\Customer;
use App\Models\CustomerSubscription;
use App\Models\Ticket;
use App\Services\SubscriptionHourService;
use App\Services\AssistanceNotificationService;
use App\Services\TicketInvoicingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class TicketController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $perPage = request('per_page', 10);
        $customerId = request('customer_id');
        $status = request('status');

        $query = Ticket::query()
            ->with(['customer', 'subscription.subscription', 'invoice', 'workOrder.timeEntries']);

        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        if ($status) {
            $query->where('status', $status);
        }

        $tickets = $query
            ->orderByDesc('id')
            ->paginate($perPage)
            ->appends(request()->query());

        $customers = Customer::query()->orderBy('company_name')->get();

        return view('tickets.index', compact('tickets', 'customers', 'customerId', 'status'));
    }

    public function create(Request $request)
    {
        $customers = Customer::query()->orderBy('company_name')->get();
        $prefillCustomerId = $request->query('customer_id');

        $selectedCustomerId = $prefillCustomerId ? (int) $prefillCustomerId : null;
        $today = Carbon::today()->toDateString();

        $customerSubscriptions = CustomerSubscription::query()
            ->with(['customer', 'subscription'])
            ->when($selectedCustomerId, function ($q) use ($selectedCustomerId) {
                return $q->where('customer_id', $selectedCustomerId);
            }, function ($q) {
                // Default: non caricare tutte le subscriptions in create, verranno caricate via endpoint.
                return $q->whereRaw('1 = 0');
            })
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderByDesc('id')
            ->get();

        return view('tickets.create', compact('customers', 'customerSubscriptions', 'prefillCustomerId'));
    }

    public function activeSubscriptions(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:subjects,id'],
        ]);

        $customerId = (int) $validated['customer_id'];
        $today = Carbon::today()->toDateString();

        $subs = CustomerSubscription::query()
            ->with(['subscription'])
            ->where('customer_id', $customerId)
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderByDesc('id')
            ->get();

        $payload = $subs->map(function (CustomerSubscription $cs) {
            $name = $cs->subscription?->name ?? 'Abbonamento';
            $remaining = (int) ($cs->remaining_minutes ?? 0);

            return [
                'id' => $cs->id,
                'label' => sprintf('#%d - %s (residuo: %d min)', $cs->id, $name, $remaining),
            ];
        })->values();

        return response()->json([
            'data' => $payload,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:subjects,id'],
            'customer_subscription_id' => [
                'nullable',
                'integer',
                Rule::exists('customer_subscriptions', 'id')->where(function ($q) use ($request) {
                    return $q->where('customer_id', $request->input('customer_id'));
                }),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(['open', 'in_progress', 'closed'])],
        ]);

        $ticket = Ticket::create([
            'customer_id' => $validated['customer_id'],
            'customer_subscription_id' => $validated['customer_subscription_id'] ?? null,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'] ?? 'open',
        ]);

        // Use non-absolute URL generation to support subdirectory deployments.
        $redirectTo = route('tickets.index', ['customer_id' => $ticket->customer_id], true);
 //7feb2026 $redirectTo = route('tickets.show', ['ticket' => $ticket->id], false);

        if (app()->environment('local')) {
            Log::info('Ticket created', [
                'ticket_id' => $ticket->id,
                'customer_id' => $ticket->customer_id,
                'customer_subscription_id' => $ticket->customer_subscription_id,
                'redirect_route' => 'tickets.index',
                'request_url' => $request->route()?->uri() ?? '[unmatched]',
                'request_host' => $request->getHost(),
            ]);
        }

          return redirect()->to($redirectTo)->with('success', 'Ticket creato con successo.');
    }

    public function show(Ticket $ticket)
    {
        $ticket->load(['customer', 'subscription.subscription', 'invoice', 'workOrder.team', 'workOrder.workers', 'workOrder.timeEntries.worker', 'workOrder.signature']);

        return view('tickets.show', compact('ticket'));
    }

    public function edit(Ticket $ticket)
    {
        $ticket->load(['customer', 'subscription.subscription']);

        $customers = Customer::query()->orderBy('company_name')->get();

        $today = Carbon::today()->toDateString();

        $customerSubscriptions = CustomerSubscription::query()
            ->with(['customer', 'subscription'])
            ->where('customer_id', (int) $ticket->customer_id)
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->orderByDesc('id')
            ->get();

        // Mantieni visibile l’abbonamento attualmente selezionato anche se non è più attivo.
        if ($ticket->customer_subscription_id) {
            $current = CustomerSubscription::query()
                ->with(['customer', 'subscription'])
                ->find($ticket->customer_subscription_id);

            if ($current && !$customerSubscriptions->contains('id', $current->id)) {
                $customerSubscriptions->prepend($current);
            }
        }

        return view('tickets.edit', compact('ticket', 'customers', 'customerSubscriptions'));
    }

    public function update(Request $request, Ticket $ticket, AssistanceNotificationService $notificationService)
    {
        $previousStatus = (string) ($ticket->status ?? 'open');

        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:subjects,id'],
            'customer_subscription_id' => [
                'nullable',
                'integer',
                Rule::exists('customer_subscriptions', 'id')->where(function ($q) use ($request) {
                    return $q->where('customer_id', $request->input('customer_id'));
                }),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['open', 'in_progress', 'closed'])],
        ]);

        $ticket->update($validated);

        if ($previousStatus !== 'closed' && $ticket->status === 'closed') {
            $notificationService->sendTicketClosedSummary($ticket, null);
        }

        return redirect()->route('tickets.index', ['customer_id' => $ticket->customer_id])
            ->with('success', 'Ticket aggiornato con successo.');
    }

    public function destroy(Ticket $ticket)
    {
        try {
            $ticket->delete();
        } catch (QueryException $exception) {
            if (!PolymorphicDeleteConstraint::matches($exception, ['work_orders.work_orderable.ticket'])) {
                throw $exception;
            }

            return back()->with('error', 'Ticket collegato a una WorkOrder: eliminazione non consentita.');
        }

        return redirect()->route('tickets.index')->with('success', 'Ticket eliminato con successo.');
    }

    public function storeWorkLog(Request $request, Ticket $ticket, SubscriptionHourService $subscriptionHourService)
    {
        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

             $userId = Auth::id();
        if (!$userId) {
            return redirect()->back()->with('error', 'Utente non autenticato.');
        }

        $ticket->load('subscription');

        if ($ticket->subscription) {
            if ($ticket->subscription->status !== 'active') {
                return redirect()->back()->with('error', 'L’abbonamento associato non è attivo.');
            }

            if ($ticket->subscription->end_date && now()->toDateString() > $ticket->subscription->end_date->toDateString()) {
                return redirect()->back()->with('error', 'L’abbonamento associato è scaduto.');
            }

            $subscriptionHourService->allocateMinutes(
                $ticket->subscription,
                $ticket,
                (int) $validated['minutes'],
                $validated['description'] ?? null,
                $userId,
            );
        } else {
            // Ticket senza abbonamento: tutti i minuti sono potenzialmente fatturabili
            $ticket->workLogs()->create([
                'user_id' => $userId,
                'minutes' => (int) $validated['minutes'],
                'included_minutes' => 0,
                'extra_minutes' => (int) $validated['minutes'],
                'deferred_minutes' => 0,
                'description' => $validated['description'] ?? 'Lavoro registrato',
            ]);

            $ticket->recalculateWorkedMinutes();
        }

        return redirect()->route('tickets.index', ['customer_id' => $ticket->customer_id])
            ->with('success', 'Work log registrato.');
    }

    public function createInvoice(Ticket $ticket, TicketInvoicingService $service)
    {
        $ticket->load(['invoice']);

        if ($ticket->invoice) {
            return redirect()->route('invoices.show', $ticket->invoice)
                ->with('success', 'Il ticket è già collegato a una fattura.');
        }

        if ($ticket->status !== 'closed') {
            return redirect()->back()->with('error', 'Puoi creare la fattura solo quando il ticket è chiuso.');
        }

        try {
            $invoice = $service->createDraftInvoiceFromTicket($ticket);
        } catch (\Throwable $e) {
            if (app()->environment('local')) {
                Log::error('Errore creazione fattura da ticket', [
                    'ticket_id' => $ticket->id,
                    'error' => class_basename($e),
                ]);
            }

            return redirect()->back()->with('error', 'Errore durante la creazione della fattura: ' . $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Fattura (bozza) creata dal ticket.');
    }

    public function closeAndCreateInvoice(Ticket $ticket, TicketInvoicingService $service, AssistanceNotificationService $notificationService)
    {
        $ticket->load(['invoice']);

        if ($ticket->invoice) {
            if ($ticket->status !== 'closed') {
                $ticket->status = 'closed';
                $ticket->save();
            }

            $notificationService->sendTicketClosedSummary($ticket, $ticket->invoice);

            return redirect()->route('invoices.show', $ticket->invoice)
                ->with('success', 'Ticket chiuso e fattura già presente.');
        }

        $ticket->status = 'closed';
        $ticket->save();

        try {
            $invoice = $service->createDraftInvoiceFromTicket($ticket);
        } catch (\Throwable $e) {
            // Se ticket con abbonamento e nessuna ora extra, la chiusura resta valida: non serve fattura.
            $msg = (string) $e->getMessage();
            if ($ticket->subscription && str_contains($msg, 'Nessuna ora extra')) {
                $notificationService->sendTicketClosedSummary($ticket, null);

                return redirect()->route('tickets.show', $ticket)
                    ->with('success', 'Ticket chiuso. Nessuna fattura necessaria (nessuna ora extra).');
            }

            if (app()->environment('local')) {
                Log::error('Errore chiusura+fattura da ticket', [
                    'ticket_id' => $ticket->id,
                    'error' => class_basename($e),
                ]);
            }

            $notificationService->sendTicketClosedSummary($ticket, null);

            return redirect()->route('tickets.show', $ticket)
                ->with('error', 'Ticket chiuso ma errore creazione fattura: ' . $e->getMessage());
        }

        $notificationService->sendTicketClosedSummary($ticket, $invoice);

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Ticket chiuso e fattura (bozza) creata.');
    }
}
