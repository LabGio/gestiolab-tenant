@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-tools me-2"></i>WorkOrder</h1>
    </div>

    <div class="mb-3">
        <form method="GET" action="{{ route('work-orders.index') }}" class="d-flex align-items-center flex-wrap" style="gap: .5rem;">
            <input type="search" name="search" placeholder="Cerca workorder, ticket, DDT, cliente..." value="{{ request('search') }}" class="form-control" style="max-width: 320px;">
            <select name="source_type" class="form-select" style="width: auto;">
                <option value="">Tutte le origini</option>
                <option value="ticket" {{ request('source_type') === 'ticket' ? 'selected' : '' }}>Solo ticket</option>
                <option value="ddt" {{ request('source_type') === 'ddt' ? 'selected' : '' }}>Solo DDT</option>
            </select>
            <label for="per_page" class="mb-0">Elementi per pagina:</label>
            <select name="per_page" onchange="this.form.submit()" class="form-select" style="width: auto;">
                <option value="5" {{ request('per_page') == 5 ? 'selected' : '' }}>5</option>
                <option value="10" {{ request('per_page') == 10 || !request('per_page') ? 'selected' : '' }}>10</option>
                <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25</option>
                <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
            </select>
            <button type="submit" class="btn btn-outline-primary">
                <i class="bi bi-search"></i> Cerca
            </button>
            <a href="{{ route('work-orders.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-x-circle"></i> Reset
            </a>
        </form>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
            <table class="table table-striped mb-0" style="table-layout: fixed;">
                <thead>
                    <tr>
                        <th style="width: 70px;">
                            <a href="{{ route('work-orders.index', array_merge(request()->query(), ['sort' => 'id', 'direction' => (request('sort') == 'id' && request('direction') == 'asc') ? 'desc' : 'asc'])) }}">ID</a>
                            @if(request('sort') == 'id')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th style="width: 160px;">Cliente</th>
                        <th style="width: 180px;">Descrizione</th>
                        <th style="width: 120px;">
                            <a href="{{ route('work-orders.index', array_merge(request()->query(), ['sort' => 'status', 'direction' => (request('sort') == 'status' && request('direction') == 'asc') ? 'desc' : 'asc'])) }}">Stato</a>
                            @if(request('sort') == 'status')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th style="width: 130px;">Team</th>
                        <th style="width: 90px; text-align: center;">Operai</th>
                        <th style="width: 90px; text-align: right;">Ore</th>
                        <th style="width: 150px;">
                            <a href="{{ route('work-orders.index', array_merge(request()->query(), ['sort' => 'scheduled_at', 'direction' => (request('sort') == 'scheduled_at' && request('direction') == 'asc') ? 'desc' : 'asc'])) }}">Pianificata</a>
                            @if(request('sort') == 'scheduled_at')
                                @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                            @endif
                        </th>
                        <th style="width: 100px;"></th>
                        <th style="width: 200px; text-align: right;">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $statusLabels = \App\Models\WorkOrder::STATUS_LABELS;
                        $statusBadgeClasses = \App\Models\WorkOrder::STATUS_BADGE_CLASSES;
                    @endphp
                    @forelse($workOrders as $workOrder)
                        @php
                            $owner = $workOrder->workOrderable;
                            $isTicket = $owner instanceof \App\Models\Ticket;
                            $customerName = $owner->customer?->company_name ?: '—';
                            $originLabel = $isTicket ? 'Ticket' : 'DDT';
                            $originReference = $isTicket
                                ? ('#' . $owner->id)
                                : ($owner->ddt_number ?: ('#' . $owner->id));
                            $originUrl = $isTicket
                                ? (app(\App\Services\TenantFeatures::class)->enabled('assistance') ? route('tickets.show', $owner) : null)
                                : route('ddts.show', $owner);
                            $manageUrl = $isTicket
                                ? (app(\App\Services\TenantFeatures::class)->enabled('assistance') ? route('tickets.work-order.edit', $owner) : null)
                                : route('ddts.work-order.edit', $owner);
                            $minutes = (int) ($workOrder->time_entries_sum_minutes ?? 0);
                            $hoursFormatted = sprintf('%d:%02d', floor($minutes / 60), $minutes % 60);
                            $description = $isTicket
                                ? ($owner->title ?: $workOrder->job_description)
                                : ($workOrder->job_description ?: $owner->notes);
                            $descriptionLabel = $description ?: '—';
                            $teamName = optional($workOrder->team)->name ?: '—';
                            $scheduledAtLabel = $workOrder->scheduled_at ? $workOrder->scheduled_at->format('d/m/Y H:i') : '—';
                        @endphp
                        <tr>
                            <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $workOrder->id }}</td>
                            <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $customerName }}">{{ $customerName }}</td>
                            <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $descriptionLabel }}">{{ $descriptionLabel }}</td>
                            <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                <span class="badge {{ $statusBadgeClasses[$workOrder->status] ?? 'bg-secondary' }}">{{ $statusLabels[$workOrder->status] ?? $workOrder->status }}</span>
                            </td>
                            <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $teamName }}">{{ $teamName }}</td>
                            <td style="text-align: center;">{{ $workOrder->workers_count }}</td>
                            <td style="text-align: right; white-space: nowrap;">{{ $hoursFormatted }}</td>
                            <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $scheduledAtLabel }}">{{ $scheduledAtLabel }}</td>
                            <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                @if($originUrl)
                                    <a href="{{ $originUrl }}" class="badge rounded-pill text-bg-light text-decoration-none border" title="Apri {{ $originLabel }} {{ $originReference }}">Vai al {{ $originLabel }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td style="text-align: right;">
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end action-menu">
                                        @if($originUrl)
                                            <li>
                                                <a class="dropdown-item action-item action-view" href="{{ $originUrl }}">
                                                    <i class="bi bi-link-45deg"></i> Apri {{ $originLabel }} {{ $originReference }}
                                                </a>
                                            </li>
                                        @endif
                                        @if($manageUrl)
                                            <li>
                                                <a class="dropdown-item action-item action-edit" href="{{ $manageUrl }}">
                                                    <i class="bi bi-tools"></i> Gestisci WorkOrder
                                                </a>
                                            </li>
                                        @endif
                                        @if($workOrder->canBeClosed())
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form method="POST" action="{{ route('work-orders.close', $workOrder) }}" onsubmit="return confirm('Chiudere questa WorkOrder? Restera solo consultabile finche non verra riaperta.')">
                                                    @csrf
                                                    <button type="submit" class="dropdown-item text-dark">
                                                        <i class="bi bi-lock"></i> Chiudi WorkOrder
                                                    </button>
                                                </form>
                                            </li>
                                        @elseif($workOrder->canBeReopened())
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <form method="POST" action="{{ route('work-orders.reopen', $workOrder) }}">
                                                    @csrf
                                                    <button type="submit" class="dropdown-item text-warning">
                                                        <i class="bi bi-unlock"></i> Riapri WorkOrder
                                                    </button>
                                                </form>
                                            </li>
                                        @endif
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">Nessuna WorkOrder trovata.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">{{ $workOrders->appends(request()->query())->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
