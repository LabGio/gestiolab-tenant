<?php

namespace App\Http\Controllers;

use App\Models\AgendaItem;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\Worker;
use App\Services\AgendaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AgendaItemController extends Controller
{
    public function __construct(private readonly AgendaService $agendaService)
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:' . implode(',', array_keys(AgendaItem::STATUS_LABELS))],
            'visibility_scope' => ['nullable', 'string', 'in:' . implode(',', array_keys(AgendaItem::VISIBILITY_LABELS))],
            'customer' => ['nullable', 'string', 'max:255'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
        ]);

        $baseQuery = AgendaItem::query()
            ->with(['customer', 'assignedAgent', 'assignedWorker', 'createdBy', 'reminders'])
            ->when(!empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(!empty($filters['visibility_scope']), fn ($query) => $query->where('visibility_scope', $filters['visibility_scope']))
            ->when(!empty($filters['customer']), function ($query) use ($filters) {
                $query->where(function ($inner) use ($filters) {
                    $inner->where('customer_name', 'like', '%' . $filters['customer'] . '%')
                        ->orWhereHas('customer', function ($customerQuery) use ($filters) {
                            $customerQuery->where('company_name', 'like', '%' . $filters['customer'] . '%');
                        });
                });
            })
            ->when(!empty($filters['from_date']), fn ($query) => $query->where('scheduled_at', '>=', AgendaItem::displayDayStartAsStorage($filters['from_date'])))
            ->when(!empty($filters['to_date']), fn ($query) => $query->where('scheduled_at', '<=', AgendaItem::displayDayEndAsStorage($filters['to_date'])));

        $agendaSummary = $this->buildSummary((clone $baseQuery)->get());

        $agendaItems = (clone $baseQuery)
            ->orderBy('scheduled_at')
            ->paginate(20)
            ->withQueryString();

        return view('agenda_items.index', [
            'agendaItems' => $agendaItems,
            'agendaSummary' => $agendaSummary,
            'filters' => $filters,
            'reminderPresets' => AgendaItem::REMINDER_PRESETS,
            'recurrenceLabels' => AgendaItem::RECURRENCE_LABELS,
            'statusLabels' => AgendaItem::STATUS_LABELS,
            'visibilityLabels' => AgendaItem::VISIBILITY_LABELS,
        ]);
    }

    public function create(): View
    {
        return view('agenda_items.create', $this->formData(new AgendaItem([
            'status' => AgendaItem::STATUS_OPEN,
            'recurrence_frequency' => AgendaItem::RECURRENCE_NONE,
            'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_ONLY,
            'send_login_alert' => true,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $agendaItem = new AgendaItem($this->validatedData($request));
        $agendaItem->markCreatedBy($request->user());
        $agendaItem->save();

        $this->agendaService->syncReminders($agendaItem, $request->input('reminder_offsets', []));

        return redirect()->route('agenda-items.index')->with('success', 'Impegno creato con successo.');
    }

    public function edit(AgendaItem $agendaItem): View
    {
        $agendaItem->load(['reminders']);

        return view('agenda_items.edit', $this->formData($agendaItem));
    }

    public function update(Request $request, AgendaItem $agendaItem): RedirectResponse
    {
        $wasCompleted = $agendaItem->status === AgendaItem::STATUS_COMPLETED;

        $agendaItem->fill($this->validatedData($request));
        $agendaItem->markUpdatedBy($request->user());
        $agendaItem->save();

        $this->agendaService->syncReminders($agendaItem, $request->input('reminder_offsets', []));

        if (!$wasCompleted && $agendaItem->status === AgendaItem::STATUS_COMPLETED) {
            $this->agendaService->createNextRecurringItem($agendaItem);
        }

        return redirect()->route('agenda-items.index')->with('success', 'Impegno aggiornato con successo.');
    }

    public function destroy(AgendaItem $agendaItem): RedirectResponse
    {
        $agendaItem->delete();

        return redirect()->route('agenda-items.index')->with('success', 'Impegno eliminato.');
    }

    private function formData(AgendaItem $agendaItem): array
    {
        return [
            'agendaItem' => $agendaItem,
            'customers' => Customer::query()->orderBy('company_name')->get(['id', 'company_name']),
            'agents' => Agent::query()->forCurrentTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'workers' => Worker::query()->forCurrentTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'statusLabels' => AgendaItem::STATUS_LABELS,
            'recurrenceLabels' => AgendaItem::RECURRENCE_LABELS,
            'visibilityLabels' => AgendaItem::VISIBILITY_LABELS,
            'reminderPresets' => AgendaItem::REMINDER_PRESETS,
        ];
    }

    private function validatedData(Request $request): array
    {
        $data = $request->validate([
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'scheduled_at' => ['required', 'date'],
            'due_at' => ['nullable', 'date'],
            'status' => ['required', 'string', 'in:' . implode(',', array_keys(AgendaItem::STATUS_LABELS))],
            'recurrence_frequency' => ['required', 'string', 'in:' . implode(',', array_keys(AgendaItem::RECURRENCE_LABELS))],
            'visibility_scope' => ['required', 'string', 'in:' . implode(',', array_keys(AgendaItem::VISIBILITY_LABELS))],
            'assigned_agent_id' => ['nullable', 'integer', Rule::exists('agents', 'id')->where('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())],
            'assigned_worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')->where('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())],
            'send_login_alert' => ['nullable', 'boolean'],
            'send_email' => ['nullable', 'boolean'],
            'reminder_offsets' => ['nullable', 'array'],
            'reminder_offsets.*' => ['integer', 'in:' . implode(',', array_keys(AgendaItem::REMINDER_PRESETS))],
        ]);

        return $this->normalizePayload($data, true);
    }

    private function normalizePayload(array $data, bool $isAdmin = false): array
    {
        $data['send_login_alert'] = (bool) ($data['send_login_alert'] ?? false);
        $data['send_email'] = (bool) ($data['send_email'] ?? false);
        $data['scheduled_at'] = AgendaItem::parseDisplayDateTime($data['scheduled_at']);
        $data['due_at'] = AgendaItem::parseDisplayDateTime($data['due_at'] ?? null);
        $data['assigned_agent_id'] = $data['assigned_agent_id'] ?? null;
        $data['assigned_worker_id'] = $data['assigned_worker_id'] ?? null;
        $data['customer_name'] = trim((string) ($data['customer_name'] ?? '')) ?: null;

        if (empty($data['subject_id']) && empty($data['customer_name'])) {
            throw ValidationException::withMessages([
                'subject_id' => 'Seleziona un cliente o inserisci un nome cliente libero.',
            ]);
        }

        if ($data['visibility_scope'] === AgendaItem::VISIBILITY_ADMIN_AGENT && empty($data['assigned_agent_id'])) {
            throw ValidationException::withMessages([
                'assigned_agent_id' => 'Seleziona un agente specifico.',
            ]);
        }

        if ($data['visibility_scope'] === AgendaItem::VISIBILITY_ADMIN_WORKER && empty($data['assigned_worker_id'])) {
            throw ValidationException::withMessages([
                'assigned_worker_id' => 'Seleziona un operaio specifico.',
            ]);
        }

        if ($data['visibility_scope'] !== AgendaItem::VISIBILITY_ADMIN_AGENT) {
            $data['assigned_agent_id'] = null;
        }

        if ($data['visibility_scope'] !== AgendaItem::VISIBILITY_ADMIN_WORKER) {
            $data['assigned_worker_id'] = null;
        }

        unset($data['reminder_offsets']);

        return $data;
    }

    private function buildSummary(Collection $agendaItems): array
    {
        return [
            'total' => $agendaItems->count(),
            'open' => $agendaItems->where('status', AgendaItem::STATUS_OPEN)->count(),
            'today' => $agendaItems->filter(fn (AgendaItem $item) => $item->isToday() && $item->isOpen())->count(),
            'soon' => $agendaItems->filter(fn (AgendaItem $item) => $item->isUpcomingSoon())->count(),
            'overdue' => $agendaItems->filter(fn (AgendaItem $item) => $item->isOverdue())->count(),
        ];
    }
}
