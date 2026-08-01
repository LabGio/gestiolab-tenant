<?php

namespace App\Http\Controllers;

use App\Models\AgendaItem;
use App\Models\Customer;
use App\Models\Worker;
use App\Services\AgendaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkerPortalAgendaController extends Controller
{
    public function __construct(private readonly AgendaService $agendaService)
    {
        $this->middleware('auth:worker');
    }

    public function index(): View
    {
        $worker = $this->currentWorker();

        $baseQuery = AgendaItem::query()
            ->with(['customer', 'reminders'])
            ->visibleToWorker($worker);

        $agendaSummary = $this->buildSummary((clone $baseQuery)->get());

        $agendaItems = (clone $baseQuery)
            ->orderBy('scheduled_at')
            ->paginate(20);

        return view('wo.agenda.index', [
            'worker' => $worker,
            'agendaItems' => $agendaItems,
            'agendaSummary' => $agendaSummary,
        ]);
    }

    public function create(): View
    {
        $worker = $this->currentWorker();

        return view('wo.agenda.create', [
            'worker' => $worker,
            'agendaItem' => new AgendaItem([
                'status' => AgendaItem::STATUS_OPEN,
                'recurrence_frequency' => AgendaItem::RECURRENCE_NONE,
                'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_WORKER,
                'send_login_alert' => true,
            ]),
            'customers' => Customer::query()->orderBy('company_name')->get(['id', 'company_name']),
            'statusLabels' => AgendaItem::STATUS_LABELS,
            'recurrenceLabels' => AgendaItem::RECURRENCE_LABELS,
            'visibilityLabels' => [
                AgendaItem::VISIBILITY_ADMIN_WORKERS => AgendaItem::VISIBILITY_LABELS[AgendaItem::VISIBILITY_ADMIN_WORKERS],
                AgendaItem::VISIBILITY_ADMIN_WORKER => AgendaItem::VISIBILITY_LABELS[AgendaItem::VISIBILITY_ADMIN_WORKER],
                AgendaItem::VISIBILITY_EVERYONE => AgendaItem::VISIBILITY_LABELS[AgendaItem::VISIBILITY_EVERYONE],
            ],
            'reminderPresets' => AgendaItem::REMINDER_PRESETS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $worker = $this->currentWorker();
        $agendaItem = new AgendaItem($this->validatedData($request, $worker));
        $agendaItem->markCreatedBy($worker);
        $agendaItem->save();

        $this->agendaService->syncReminders($agendaItem, $request->input('reminder_offsets', []));

        return redirect()->route('wo.agenda.index')->with('success', 'Impegno salvato nel tuo portale.');
    }

    public function edit(AgendaItem $agendaItem): View
    {
        $worker = $this->currentWorker();
        abort_unless($agendaItem->canBeManagedByWorker($worker), 403);

        $agendaItem->load('reminders');

        return view('wo.agenda.edit', [
            'worker' => $worker,
            'agendaItem' => $agendaItem,
            'customers' => Customer::query()->orderBy('company_name')->get(['id', 'company_name']),
            'statusLabels' => AgendaItem::STATUS_LABELS,
            'recurrenceLabels' => AgendaItem::RECURRENCE_LABELS,
            'visibilityLabels' => [
                AgendaItem::VISIBILITY_ADMIN_WORKERS => AgendaItem::VISIBILITY_LABELS[AgendaItem::VISIBILITY_ADMIN_WORKERS],
                AgendaItem::VISIBILITY_ADMIN_WORKER => AgendaItem::VISIBILITY_LABELS[AgendaItem::VISIBILITY_ADMIN_WORKER],
                AgendaItem::VISIBILITY_EVERYONE => AgendaItem::VISIBILITY_LABELS[AgendaItem::VISIBILITY_EVERYONE],
            ],
            'reminderPresets' => AgendaItem::REMINDER_PRESETS,
        ]);
    }

    public function update(Request $request, AgendaItem $agendaItem): RedirectResponse
    {
        $worker = $this->currentWorker();
        abort_unless($agendaItem->canBeManagedByWorker($worker), 403);

        $wasCompleted = $agendaItem->status === AgendaItem::STATUS_COMPLETED;

        $agendaItem->fill($this->validatedData($request, $worker));
        $agendaItem->markUpdatedBy($worker);
        $agendaItem->save();

        $this->agendaService->syncReminders($agendaItem, $request->input('reminder_offsets', []));

        if (!$wasCompleted && $agendaItem->status === AgendaItem::STATUS_COMPLETED) {
            $this->agendaService->createNextRecurringItem($agendaItem);
        }

        return redirect()->route('wo.agenda.index')->with('success', 'Impegno aggiornato.');
    }

    private function validatedData(Request $request, Worker $worker): array
    {
        $allowedVisibilityScopes = [
            AgendaItem::VISIBILITY_ADMIN_WORKERS,
            AgendaItem::VISIBILITY_ADMIN_WORKER,
            AgendaItem::VISIBILITY_EVERYONE,
        ];

        $data = $request->validate([
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'scheduled_at' => ['required', 'date'],
            'due_at' => ['nullable', 'date'],
            'status' => ['required', 'string', 'in:' . implode(',', array_keys(AgendaItem::STATUS_LABELS))],
            'recurrence_frequency' => ['required', 'string', 'in:' . implode(',', array_keys(AgendaItem::RECURRENCE_LABELS))],
            'visibility_scope' => ['required', 'string', 'in:' . implode(',', $allowedVisibilityScopes)],
            'send_login_alert' => ['nullable', 'boolean'],
            'send_email' => ['nullable', 'boolean'],
            'reminder_offsets' => ['nullable', 'array'],
            'reminder_offsets.*' => ['integer', 'in:' . implode(',', array_keys(AgendaItem::REMINDER_PRESETS))],
        ]);

        $data['assigned_agent_id'] = null;
        $data['assigned_worker_id'] = $data['visibility_scope'] === AgendaItem::VISIBILITY_ADMIN_WORKER ? $worker->id : null;
        $data['send_login_alert'] = (bool) ($data['send_login_alert'] ?? false);
        $data['send_email'] = (bool) ($data['send_email'] ?? false);
        $data['scheduled_at'] = AgendaItem::parseDisplayDateTime($data['scheduled_at']);
        $data['due_at'] = AgendaItem::parseDisplayDateTime($data['due_at'] ?? null);
        $data['customer_name'] = trim((string) ($data['customer_name'] ?? '')) ?: null;

        if (empty($data['subject_id']) && empty($data['customer_name'])) {
            throw ValidationException::withMessages([
                'subject_id' => 'Seleziona un cliente o inserisci un nome cliente libero.',
            ]);
        }

        unset($data['reminder_offsets']);

        return $data;
    }

    private function currentWorker(): Worker
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        return $worker;
    }

    private function buildSummary(Collection $agendaItems): array
    {
        return [
            'total' => $agendaItems->count(),
            'owned' => $agendaItems->filter(fn (AgendaItem $item) => $item->created_by_type === Worker::class)->count(),
            'today' => $agendaItems->filter(fn (AgendaItem $item) => $item->isToday() && $item->isOpen())->count(),
            'soon' => $agendaItems->filter(fn (AgendaItem $item) => $item->isUpcomingSoon())->count(),
            'overdue' => $agendaItems->filter(fn (AgendaItem $item) => $item->isOverdue())->count(),
        ];
    }
}
