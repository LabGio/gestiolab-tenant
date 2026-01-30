<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerSubscription;
use App\Models\Ticket;
use App\Services\SubscriptionHourService;
use App\Services\TicketInvoicingService;
use Illuminate\Http\Request;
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

        $query = Ticket::query()->with(['customer', 'subscription.subscription', 'invoice']);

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

        $customerSubscriptions = CustomerSubscription::query()
            ->with(['customer', 'subscription'])
            ->where('status', 'active')
            ->orderByDesc('id')
            ->get();

        return view('tickets.create', compact('customers', 'customerSubscriptions', 'prefillCustomerId'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'customer_subscription_id' => [
                'required',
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
            'customer_subscription_id' => $validated['customer_subscription_id'],
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'] ?? 'open',
        ]);

        //$redirectTo = route('tickets.index', ['customer_id' => $ticket->customer_id]);
 $redirectTo = route('tickets.show', ['ticket' => $ticket->id], false);

        if (app()->environment('local')) {
            Log::info('Ticket created', [
                'ticket_id' => $ticket->id,
                'customer_id' => $ticket->customer_id,
                'customer_subscription_id' => $ticket->customer_subscription_id,
                'redirect_to' => $redirectTo,
                'request_url' => $request->fullUrl(),
                'request_host' => $request->getHost(),
            ]);
        }

          return redirect()->to($redirectTo)->with('success', 'Ticket creato con successo.');
    }

    public function show(Ticket $ticket)
    {
        $ticket->load(['customer', 'subscription.subscription', 'workLogs.user', 'invoice']);

        return view('tickets.show', compact('ticket'));
    }

    public function edit(Ticket $ticket)
    {
        $ticket->load(['customer', 'subscription.subscription']);

        $customers = Customer::query()->orderBy('company_name')->get();
        $customerSubscriptions = CustomerSubscription::query()
            ->with(['customer', 'subscription'])
            ->orderByDesc('id')
            ->get();

        return view('tickets.edit', compact('ticket', 'customers', 'customerSubscriptions'));
    }

    public function update(Request $request, Ticket $ticket)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'customer_subscription_id' => [
                'required',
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

        return redirect()->route('tickets.index', ['customer_id' => $ticket->customer_id])
            ->with('success', 'Ticket aggiornato con successo.');
    }

    public function destroy(Ticket $ticket)
    {
        $ticket->delete();

        return redirect()->route('tickets.index')->with('success', 'Ticket eliminato con successo.');
    }

    public function storeWorkLog(Request $request, Ticket $ticket, SubscriptionHourService $subscriptionHourService)
    {
        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $ticket->load('subscription');

        if (!$ticket->subscription) {
            return redirect()->back()->with('error', 'Nessun abbonamento associato al ticket.');
        }

        if ($ticket->subscription->status !== 'active') {
            return redirect()->back()->with('error', 'L’abbonamento associato non è attivo.');
        }

        $subscriptionHourService->allocateMinutes(
            $ticket->subscription,
            $ticket,
            (int) $validated['minutes'],
            $validated['description'] ?? null
        );

        return redirect()->route('tickets.index', ['customer_id' => $ticket->customer_id])
            ->with('success', 'Work log registrato e ore scalate.');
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
                    'error' => $e->getMessage(),
                ]);
            }

            return redirect()->back()->with('error', 'Errore durante la creazione della fattura: ' . $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Fattura (bozza) creata dal ticket.');
    }

    public function closeAndCreateInvoice(Ticket $ticket, TicketInvoicingService $service)
    {
        $ticket->load(['invoice']);

        if ($ticket->invoice) {
            if ($ticket->status !== 'closed') {
                $ticket->status = 'closed';
                $ticket->save();
            }

            return redirect()->route('invoices.show', $ticket->invoice)
                ->with('success', 'Ticket chiuso e fattura già presente.');
        }

        $ticket->status = 'closed';
        $ticket->save();

        try {
            $invoice = $service->createDraftInvoiceFromTicket($ticket);
        } catch (\Throwable $e) {
            if (app()->environment('local')) {
                Log::error('Errore chiusura+fattura da ticket', [
                    'ticket_id' => $ticket->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return redirect()->route('tickets.show', $ticket)
                ->with('error', 'Ticket chiuso ma errore creazione fattura: ' . $e->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('success', 'Ticket chiuso e fattura (bozza) creata.');
    }
}
