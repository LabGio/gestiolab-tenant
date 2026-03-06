<?php

namespace App\Http\Controllers;

use App\Models\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;

class WorkerController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index()
    {
        $workers = Worker::query()->orderBy('name')->paginate(20);
        return view('workers.index', compact('workers'));
    }

    public function create()
    {
        return view('workers.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:workers,email',
            'is_active' => 'sometimes|boolean',
        ]);

        $data['password'] = Hash::make(Str::random(32));
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        $worker = Worker::create($data);

        $status = PasswordBroker::broker('workers')->sendResetLink(['email' => $worker->email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return redirect()->route('workers.index')->with('success', 'Operaio creato con successo. Email di reset password inviata.');
        }

        return redirect()->route('workers.index')->with('warning', 'Operaio creato con successo, ma non è stato possibile inviare la mail di reset password.');
    }

    public function edit(Worker $worker)
    {
        return view('workers.edit', compact('worker'));
    }

    public function update(Request $request, Worker $worker)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:workers,email,' . $worker->id,
            'is_active' => 'sometimes|boolean',
        ]);

        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        $worker->update($data);

        return redirect()->route('workers.index')->with('success', 'Operaio aggiornato con successo.');
    }

    public function sendPasswordReset(Worker $worker)
    {
        $status = PasswordBroker::broker('workers')->sendResetLink(['email' => $worker->email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return back()->with('success', 'Email di reset password inviata all\'operaio.');
        }

        return back()->with('error', 'Impossibile inviare la mail di reset password all\'operaio.');
    }

    public function destroy(Worker $worker)
    {
        $worker->delete();
        return redirect()->route('workers.index')->with('success', 'Operaio eliminato con successo.');
    }
}
