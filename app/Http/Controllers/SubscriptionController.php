<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use Illuminate\Http\Request;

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
        return view('subscriptions.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'monthly_hours' => 'required|integer|min:0',
            'hourly_rate' => 'required|numeric|min:0',
            'price' => 'nullable|numeric|min:0',
            'duration_months' => 'required|integer|min:1',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);

        if (!array_key_exists('price', $validated) || $validated['price'] === null || $validated['price'] === '') {
            $validated['price'] = (float) $validated['monthly_hours'] * (float) $validated['hourly_rate'];
        }

        Subscription::create($validated);

        return redirect()->route('subscriptions.index')->with('success', 'Abbonamento creato con successo.');
    }

    public function show(Subscription $subscription)
    {
        return view('subscriptions.show', compact('subscription'));
    }

    public function edit(Subscription $subscription)
    {
        return view('subscriptions.edit', compact('subscription'));
    }

    public function update(Request $request, Subscription $subscription)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'monthly_hours' => 'required|integer|min:0',
            'hourly_rate' => 'required|numeric|min:0',
            'price' => 'nullable|numeric|min:0',
            'duration_months' => 'required|integer|min:1',
            'is_active' => 'nullable|boolean',
        ]);

        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);

        if (!array_key_exists('price', $validated) || $validated['price'] === null || $validated['price'] === '') {
            $validated['price'] = (float) $validated['monthly_hours'] * (float) $validated['hourly_rate'];
        }

        $subscription->update($validated);

        return redirect()->route('subscriptions.index')->with('success', 'Abbonamento aggiornato con successo.');
    }

    public function destroy(Subscription $subscription)
    {
        $subscription->delete();

        return redirect()->route('subscriptions.index')->with('success', 'Abbonamento eliminato con successo.');
    }
}
