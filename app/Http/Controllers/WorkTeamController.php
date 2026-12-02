<?php

namespace App\Http\Controllers;

use App\Models\WorkTeam;
use App\Models\Worker;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkTeamController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index()
    {
        $teams = WorkTeam::query()->orderBy('name')->paginate(20);
        return view('work_teams.index', compact('teams'));
    }

    public function create()
    {
        $workers = Worker::query()->forCurrentTenant()->orderBy('name')->get();
        return view('work_teams.create', compact('workers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:work_teams,name',
            'description' => 'nullable|string',
            'is_active' => 'sometimes|boolean',
            'worker_ids' => 'array',
            'worker_ids.*' => ['integer', Rule::exists('workers', 'id')->where('tenant_id', app(TenantContext::class)->current()->getKey())],
        ]);

        DB::transaction(function () use ($data): void {
            $team = WorkTeam::create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            $team->workers()->sync($data['worker_ids'] ?? []);
        });

        return redirect()->route('work-teams.index')->with('success', 'Team creato con successo.');
    }

    public function edit(WorkTeam $workTeam)
    {
        $workers = Worker::query()->forCurrentTenant()->orderBy('name')->get();
        $workTeam->load('workers');
        return view('work_teams.edit', compact('workTeam', 'workers'));
    }

    public function update(Request $request, WorkTeam $workTeam)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:work_teams,name,' . $workTeam->id,
            'description' => 'nullable|string',
            'is_active' => 'sometimes|boolean',
            'worker_ids' => 'array',
            'worker_ids.*' => ['integer', Rule::exists('workers', 'id')->where('tenant_id', app(TenantContext::class)->current()->getKey())],
        ]);

        DB::transaction(function () use ($data, $workTeam): void {
            $workTeam->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);
            $workTeam->workers()->sync($data['worker_ids'] ?? []);
        });

        return redirect()->route('work-teams.index')->with('success', 'Team aggiornato con successo.');
    }

    public function destroy(WorkTeam $workTeam)
    {
        $workTeam->delete();
        return redirect()->route('work-teams.index')->with('success', 'Team eliminato con successo.');
    }
}
