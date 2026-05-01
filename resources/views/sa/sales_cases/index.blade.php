@extends('sa.layouts.app')

@section('content')
<section class="sa-hero mb-4">
    <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
        <div>
            <div class="text-uppercase small text-muted fw-semibold">Le tue pratiche</div>
            <h1 class="h3 mb-1">Ciao {{ $agent->name }}</h1>
            <div class="text-muted">Gestisci qui le pratiche assegnate e aggiorna note ed esiti.</div>
        </div>
        <div class="row g-2 m-0 text-center">
            <div class="col-auto"><div class="card sa-card"><div class="card-body py-2 px-3"><div class="small text-muted">In attesa</div><div class="fs-4 fw-semibold">{{ $summary['pending'] }}</div></div></div></div>
            <div class="col-auto"><div class="card sa-card"><div class="card-body py-2 px-3"><div class="small text-muted">Aperte</div><div class="fs-4 fw-semibold">{{ $summary['open'] }}</div></div></div></div>
            <div class="col-auto"><div class="card sa-card"><div class="card-body py-2 px-3"><div class="small text-muted">Vendute</div><div class="fs-4 fw-semibold">{{ $summary['won'] }}</div></div></div></div>
        </div>
    </div>
</section>

<div class="card sa-card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Cliente</th>
                        <th>Pratica</th>
                        <th>Prodotto</th>
                        <th>Stato</th>
                        <th class="text-end">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($salesCases as $salesCase)
                        <tr>
                            <td>#{{ $salesCase->id }}</td>
                            <td>{{ $salesCase->customer?->company_name }}</td>
                            <td>{{ $salesCase->title }}</td>
                            <td>{{ $salesCase->product?->name ?? '-' }}</td>
                            <td><span class="badge text-bg-light">{{ $salesCase->status_label }}</span></td>
                            <td class="text-end"><a href="{{ route('sa.sales-cases.show', $salesCase) }}" class="btn btn-sm btn-outline-primary">Apri</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Nessuna pratica assegnata.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-3">{{ $salesCases->links() }}</div>
    </div>
</div>
@endsection
