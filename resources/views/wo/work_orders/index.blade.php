@extends('wo.layouts.app')

@section('content')
<h1 class="h4 mb-3">Le mie WorkOrder</h1>

<div class="list-group">
    @forelse($workOrders as $wo)
        <a class="list-group-item list-group-item-action" href="{{ route('wo.work-orders.show', $wo) }}">
            <div class="d-flex w-100 justify-content-between">
                <h5 class="mb-1">DDT {{ $wo->ddt->ddt_number ?: ('#'.$wo->ddt->id) }}</h5>
                <small class="text-muted">{{ $wo->status }}</small>
            </div>
            <div class="mb-1">{{ optional($wo->ddt->customer)->company_name }}</div>
            <small class="text-muted">Team: {{ optional($wo->team)->name ?: '-' }}</small>
        </a>
    @empty
        <div class="alert alert-info">Nessuna WorkOrder assegnata.</div>
    @endforelse
</div>

<div class="mt-3">
    {{ $workOrders->links() }}
</div>
@endsection
