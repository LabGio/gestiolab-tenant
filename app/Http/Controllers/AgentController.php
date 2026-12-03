<?php

namespace App\Http\Controllers;

use App\Support\PolymorphicDeleteConstraint;
use App\Support\AccountEmailValidation;
use Illuminate\Database\QueryException;
use App\Models\Agent;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AgentController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index()
    {
        $agents = Agent::query()->forCurrentTenant()->withCount('salesCases')->orderBy('name')->paginate(20);

        return view('agents.index', compact('agents'));
    }

    public function create()
    {
        return redirect()->route('users.create', ['role' => 'agent']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('account_email_registry', 'email')],
            'phone' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'is_active' => 'sometimes|boolean',
        ]);

        $data['password'] = Hash::make(Str::random(32));
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        $agent = new Agent($data);
        $agent->tenant()->associate(app(TenantContext::class)->current());
        AccountEmailValidation::run(fn () => $agent->save());

        $status = PasswordBroker::broker('agents')->sendResetLink(['email' => $agent->email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return redirect()->route('agents.index')->with('success', 'Agente creato con successo. Email di reset password inviata.');
        }

        return redirect()->route('agents.index')->with('warning', 'Agente creato con successo, ma non e stato possibile inviare la mail di reset password.');
    }

    public function edit(Agent $agent)
    {
        return view('agents.edit', compact('agent'));
    }

    public function update(Request $request, Agent $agent)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('account_email_registry', 'email')->ignore($agent->normalized_account_email, 'email')],
            'phone' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'is_active' => 'sometimes|boolean',
        ]);

        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        AccountEmailValidation::run(fn () => $agent->update($data));

        return redirect()->route('agents.index')->with('success', 'Agente aggiornato con successo.');
    }

    public function sendPasswordReset(Agent $agent)
    {
        $status = PasswordBroker::broker('agents')->sendResetLink(['email' => $agent->email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return back()->with('success', 'Email di reset password inviata all\'agente.');
        }

        return back()->with('error', 'Impossibile inviare la mail di reset password all\'agente.');
    }

    public function destroy(Agent $agent)
    {
        try {
            $agent->delete();
        } catch (QueryException $exception) {
            if (!PolymorphicDeleteConstraint::matches($exception, [
                'work_orders.closed_by.agent', 'work_orders.reopened_by.agent',
                'agenda_items.created_by.agent', 'agenda_items.updated_by.agent',
            ])) {
                throw $exception;
            }

            return back()->with('error', 'Agente collegato a eventi agenda o WorkOrder: eliminazione non consentita.');
        }

        return redirect()->route('agents.index')->with('success', 'Agente eliminato con successo.');
    }
}
