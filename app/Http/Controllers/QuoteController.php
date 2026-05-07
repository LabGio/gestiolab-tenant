<?php

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Services\QuoteWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class QuoteController extends Controller
{
    private QuoteWorkflowService $quoteWorkflowService;

    public function __construct(QuoteWorkflowService $quoteWorkflowService)
    {
        $this->middleware('auth');
        $this->quoteWorkflowService = $quoteWorkflowService;
    }

    public function index()
    {
        $perPage = request('per_page', 10);
        $search = request('search', null);
        $sort = request('sort', 'id');
        $direction = request('direction', 'asc') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['id', 'quote_number', 'quote_date', 'total', 'status', 'created_at', 'customer'];

        $query = Quote::query();

        if ($search) {
            $statusIt = [
                'draft' => 'Bozza',
                'sent' => 'Inviato',
                'accepted' => 'Accettato',
                'rejected' => 'Rifiutato',
                'converted' => 'Convertito',
            ];
            $searchNormalized = strtolower(trim((string) $search));
            $matchingStatusCodes = [];
            if ($searchNormalized !== '') {
                foreach ($statusIt as $code => $label) {
                    if (str_contains(strtolower($label), $searchNormalized)) {
                        $matchingStatusCodes[] = $code;
                    }
                }
            }

            $query->where(function ($q) use ($search, $matchingStatusCodes) {
                $q->where('quote_number', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->when(!empty($matchingStatusCodes), function ($qs) use ($matchingStatusCodes) {
                      $qs->orWhereIn('status', $matchingStatusCodes);
                  })
                  ->orWhereHas('customer', function ($qc) use ($search) {
                      $qc->where('company_name', 'like', "%{$search}%");
                  });
            });
        }

        if (in_array($sort, $allowedSorts, true)) {
            if ($sort === 'customer') {
                $query->leftJoin('subjects as customers', 'quotes.customer_id', '=', 'customers.id')
                      ->select('quotes.*')
                      ->orderBy('customers.company_name', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }
        }

        $quotes = $query->with('customer')->paginate($perPage)->appends(request()->query());

        return view('quotes.index', compact('quotes'));
    }

    public function create()
    {
        $quote = new Quote([
            'quote_date' => now()->toDateString(),
            'status' => 'draft',
        ]);

        return view('quotes.create', array_merge(
            $this->quoteWorkflowService->formData(),
            [
                'quote' => $quote,
                'customerLocked' => false,
                'layoutView' => 'layouts.app',
                'pageTitle' => 'Nuovo Preventivo',
                'formAction' => route('quotes.store'),
                'formMethod' => 'POST',
                'cancelUrl' => route('quotes.index'),
                'submitLabel' => 'Salva',
                'allowProductCreation' => true,
            ]
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->quoteWorkflowService->rules());
        $result = $this->quoteWorkflowService->save($data);

        if ($result['order']) {
            return redirect()->route('orders.show', $result['order'])->with('success', $result['message']);
        }

        return redirect()->route('quotes.index')->with('success', $result['message']);
    }

    public function show(string $id)
    {
        $quote = Quote::with('customer', 'items.product')->findOrFail($id);
        return view('quotes.show', compact('quote'));
    }

    public function edit(string $id)
    {
        $quote = Quote::with('customer', 'items.product')->findOrFail($id);

        return view('quotes.edit', array_merge(
            $this->quoteWorkflowService->formData($quote),
            [
                'quote' => $quote,
                'customerLocked' => false,
                'layoutView' => 'layouts.app',
                'pageTitle' => 'Modifica Preventivo',
                'formAction' => route('quotes.update', $quote),
                'formMethod' => 'PUT',
                'cancelUrl' => route('quotes.index'),
                'submitLabel' => 'Aggiorna',
                'allowProductCreation' => true,
            ]
        ));
    }

    public function update(Request $request, string $id)
    {
        $quote = Quote::findOrFail($id);
        $data = $request->validate($this->quoteWorkflowService->rules());
        $result = $this->quoteWorkflowService->save($data, $quote);

        if ($result['order']) {
            return redirect()->route('orders.show', $result['order'])->with('success', $result['message']);
        }

        return redirect()->route('quotes.index')->with('success', $result['message']);
    }

    public function destroy(string $id)
    {
        $quote = Quote::findOrFail($id);
        $quote->delete();

        return redirect()->route('quotes.index')->with('success', 'Preventivo eliminato con successo.');
    }

    public function pdf(string $id)
    {
        $quote = Quote::with('customer', 'items.product')->findOrFail($id);

        $filename = 'preventivo_' . ($quote->quote_number ?: $quote->id) . '.pdf';
        return $this->quoteWorkflowService->buildPdf($quote)->stream($filename);
    }

    public function sendPdfEmail(string $id)
    {
        $quote = Quote::with('customer', 'items.product')->findOrFail($id);

        try {
            $email = $this->quoteWorkflowService->sendPdfEmail($quote, Auth::user());
        } catch (ValidationException $e) {
            $errors = collect($e->errors())->flatten()->implode(' ');

            return redirect()->back()->with('error', $errors);
        }

        return redirect()->back()->with('success', 'Preventivo inviato via email a ' . $email . '.');
    }
}
