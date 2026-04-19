@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1><i class="bi bi-diagram-3 me-2"></i>Piano dei conti</h1>
            <div class="text-muted">{{ $piano->name ?? '—' }} @if($company)· Azienda: {{ $company->company_name }}@endif</div>
        </div>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline-secondary">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <a href="{{ route('accounting.codici-iva.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-percent"></i> Codici IVA
            </a>
            <a href="{{ route('accounting.conti.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-lg"></i> Nuovo conto
            </a>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped mb-0 align-middle">
                    <thead>
                        <tr>
                            <th style="width: 120px;">Codice</th>
                            <th>Nome</th>
                            <th style="width: 150px;">Tipo</th>
                            <th style="width: 150px;">Sistema</th>
                            <th style="width: 180px;">IVA default</th>
                            <th style="width: 150px;">Movimentabile</th>
                            <th style="width: 120px;">Attivo</th>
                            <th style="width: 140px;" class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($conti as $c)
                            <tr>
                                <td class="fw-semibold">{{ $c->code }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $c->name }}</div>
                                    @if($c->description && $c->description !== $c->name)
                                        <div class="text-muted small">{{ $c->description }}</div>
                                    @endif
                                    @if($c->parent)
                                        <div class="text-muted small">Parent: {{ $c->parent->code }} - {{ $c->parent->name }}</div>
                                    @endif
                                </td>
                                <td><span class="badge bg-light text-dark text-capitalize">{{ $c->type }}</span></td>
                                <td>
                                    @if($c->system_key)
                                        <span class="badge bg-info text-dark">{{ $c->system_key }}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($c->defaultCodiceIva)
                                        <div class="fw-semibold">{{ $c->defaultCodiceIva->code }}</div>
                                        <div class="text-muted small">{{ $c->defaultCodiceIva->description }}</div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $c->is_postable ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $c->is_postable ? 'SI' : 'NO' }}
                                    </span>
                                </td>
                                <td>
                                    <span class="badge {{ $c->is_active ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $c->is_active ? 'SI' : 'NO' }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('accounting.conti.edit', $c) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-pencil"></i> Modifica
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Nessun conto</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
