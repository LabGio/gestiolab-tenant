<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\SalesCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AgentPortalSalesCaseController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:agent');
    }

    public function index()
    {
        /** @var Agent $agent */
        $agent = Auth::guard('agent')->user();

        $salesCases = SalesCase::query()
            ->with(['customer', 'product'])
            ->where('agent_id', $agent->id)
            ->latest('id')
            ->paginate(20);

        $summary = [
            'pending' => SalesCase::query()->where('agent_id', $agent->id)->where('status', SalesCase::STATUS_PENDING)->count(),
            'open' => SalesCase::query()->where('agent_id', $agent->id)->whereIn('status', [SalesCase::STATUS_ACCEPTED, SalesCase::STATUS_IN_PROGRESS, SalesCase::STATUS_ON_HOLD])->count(),
            'won' => SalesCase::query()->where('agent_id', $agent->id)->where('status', SalesCase::STATUS_WON)->count(),
        ];

        return view('sa.sales_cases.index', compact('agent', 'salesCases', 'summary'));
    }

    public function show(SalesCase $salesCase)
    {
        $agent = $this->currentAgent();
        $this->assertOwnership($salesCase, $agent);

        $salesCase->load(['customer', 'product', 'quote.order', 'quotes.order']);

        return view('sa.sales_cases.show', compact('agent', 'salesCase'));
    }

    public function accept(SalesCase $salesCase)
    {
        $agent = $this->currentAgent();
        $this->assertOwnership($salesCase, $agent);

        if ($salesCase->status !== SalesCase::STATUS_PENDING) {
            return back()->with('warning', 'La pratica non e piu in attesa di accettazione.');
        }

        $salesCase->update([
            'status' => SalesCase::STATUS_ACCEPTED,
            'accepted_at' => $salesCase->accepted_at ?: now(),
        ]);

        return redirect()->route('sa.sales-cases.show', $salesCase)->with('success', 'Pratica accettata.');
    }

    public function reject(Request $request, SalesCase $salesCase)
    {
        $agent = $this->currentAgent();
        $this->assertOwnership($salesCase, $agent);

        if ($salesCase->status !== SalesCase::STATUS_PENDING) {
            return back()->with('warning', 'La pratica non e piu rifiutabile.');
        }

        $data = $request->validate([
            'result_reason' => ['required', 'string', 'max:255'],
            'agent_notes' => ['nullable', 'string'],
        ]);

        $salesCase->update([
            'status' => SalesCase::STATUS_REJECTED_BY_AGENT,
            'result_reason' => $data['result_reason'],
            'agent_notes' => $data['agent_notes'] ?? $salesCase->agent_notes,
            'last_outcome_at' => now(),
        ]);

        return redirect()->route('sa.sales-cases.show', $salesCase)->with('success', 'Pratica rifiutata e restituita all\'amministrazione.');
    }

    public function update(Request $request, SalesCase $salesCase)
    {
        $agent = $this->currentAgent();
        $this->assertOwnership($salesCase, $agent);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', [
                SalesCase::STATUS_ACCEPTED,
                SalesCase::STATUS_IN_PROGRESS,
                SalesCase::STATUS_ON_HOLD,
                SalesCase::STATUS_WON,
                SalesCase::STATUS_LOST,
            ])],
            'agent_notes' => ['nullable', 'string'],
            'result_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($salesCase->status === SalesCase::STATUS_PENDING && $data['status'] !== SalesCase::STATUS_ACCEPTED) {
            return back()->with('error', 'La pratica va prima accettata.');
        }

        $updates = [
            'status' => $data['status'],
            'agent_notes' => $data['agent_notes'] ?? null,
            'result_reason' => $data['result_reason'] ?? null,
        ];

        if (in_array($data['status'], [SalesCase::STATUS_ACCEPTED, SalesCase::STATUS_IN_PROGRESS], true) && !$salesCase->accepted_at) {
            $updates['accepted_at'] = now();
        }

        if (in_array($data['status'], [SalesCase::STATUS_WON, SalesCase::STATUS_LOST], true)) {
            $updates['accepted_at'] = $salesCase->accepted_at ?: now();
            $updates['closed_at'] = now();
            $updates['last_outcome_at'] = now();
        } elseif ($salesCase->isClosed()) {
            $updates['closed_at'] = null;
        }

        $salesCase->update($updates);

        return redirect()->route('sa.sales-cases.show', $salesCase)->with('success', 'Pratica aggiornata.');
    }

    private function currentAgent(): Agent
    {
        /** @var Agent $agent */
        $agent = Auth::guard('agent')->user();

        return $agent;
    }

    private function assertOwnership(SalesCase $salesCase, Agent $agent): void
    {
        abort_unless((int) $salesCase->agent_id === (int) $agent->id, 403);
    }
}
