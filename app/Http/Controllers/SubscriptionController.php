<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $perPage = request('per_page', 10);

        $subscriptions = Subscription::query()
            ->orderByDesc('id')
            ->paginate($perPage)
            ->appends(request()->query());

        return view('subscriptions.index', compact('subscriptions'));
    }

    public function create()
    {
        $typeOptions = Subscription::typeOptions();

        return view('subscriptions.create', compact('typeOptions'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateAndNormalize($request);

        Subscription::create($validated);

        return redirect()->route('subscriptions.index')->with('success', 'Abbonamento creato con successo.');
    }

    public function show(Subscription $subscription)
    {
        return view('subscriptions.show', compact('subscription'));
    }

    public function edit(Subscription $subscription)
    {
        $typeOptions = Subscription::typeOptions();

        return view('subscriptions.edit', compact('subscription', 'typeOptions'));
    }

    public function update(Request $request, Subscription $subscription)
    {
        $validated = $this->validateAndNormalize($request);

        $subscription->update($validated);

        return redirect()->route('subscriptions.index')->with('success', 'Abbonamento aggiornato con successo.');
    }

    public function destroy(Subscription $subscription)
    {
        $subscription->delete();

        return redirect()->route('subscriptions.index')->with('success', 'Abbonamento eliminato con successo.');
    }

    private function validateAndNormalize(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(array_keys(Subscription::typeOptions()))],
            'monthly_hours' => ['nullable', 'integer', 'min:0'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'duration_months' => ['required', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);

        if (($validated['type'] ?? Subscription::TYPE_HOURLY) === Subscription::TYPE_FLAT_RATE) {
            $validated['monthly_hours'] = 0;
            $validated['hourly_rate'] = 0;
            $validated['price'] = (float) ($validated['price'] ?? 0);

            if ($validated['price'] <= 0) {
                return back()->withErrors([
                    'price' => 'Per un abbonamento forfettario il prezzo totale è obbligatorio.',
                ])->withInput()->throwResponse();
            }

            return $validated;
        }

        $validated['monthly_hours'] = (int) ($validated['monthly_hours'] ?? 0);
        $validated['hourly_rate'] = (float) ($validated['hourly_rate'] ?? 0);

        if ($validated['monthly_hours'] <= 0) {
            return back()->withErrors([
                'monthly_hours' => 'Per un abbonamento a scalare le ore devono essere maggiori di zero.',
            ])->withInput()->throwResponse();
        }

        if ($validated['hourly_rate'] <= 0) {
            return back()->withErrors([
                'hourly_rate' => 'Per un abbonamento a scalare il costo orario deve essere maggiore di zero.',
            ])->withInput()->throwResponse();
        }

        if (!array_key_exists('price', $validated) || $validated['price'] === null || $validated['price'] === '') {
            $validated['price'] = (float) $validated['monthly_hours'] * (float) $validated['hourly_rate'];
        }

        return $validated;
    }
}
