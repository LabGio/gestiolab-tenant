@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1><i class="bi bi-percent me-2"></i>Codici IVA</h1>
            <div class="text-muted">Gestione aliquote, regole speciali e conti automatici.</div>
        </div>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline-secondary">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <a href="{{ route('accounting.codici-iva.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-lg"></i> Nuovo codice IVA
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
                            <th>Descrizione</th>
                            <th style="width: 110px;">Aliquota</th>
                            <th style="width: 120px;">Ambito</th>
                            <th style="width: 150px;">Regola</th>
                            <th style="width: 120px;">Detraibilità</th>
                            <th style="width: 120px;">Attivo</th>
                            <th style="width: 140px;" class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($codiciIva as $codiceIva)
                            <tr>
                                <td class="fw-semibold">{{ $codiceIva->code }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $codiceIva->description }}</div>
                                    <div class="text-muted small">
                                        Natura: {{ $codiceIva->nature ?: '—' }}
                                        @if($codiceIva->contoVendite)
                                            · Vendite: {{ $codiceIva->contoVendite->formatted_code }}
                                        @endif
                                        @if($codiceIva->contoAcquisti)
                                            · Acquisti: {{ $codiceIva->contoAcquisti->formatted_code }}
                                        @endif
                                    </div>
                                </td>
                                <td>{{ rtrim(rtrim(number_format((float) $codiceIva->rate, 2, '.', ''), '0'), '.') }}%</td>
                                <td><span class="badge bg-light text-dark text-capitalize">{{ $codiceIva->scope }}</span></td>
                                <td><span class="badge bg-info text-dark">{{ $codiceIva->special_rule }}</span></td>
                                <td>{{ number_format((float) $codiceIva->detraibilita_percent, 2, ',', '.') }}%</td>
                                <td>
                                    <span class="badge {{ $codiceIva->is_active ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $codiceIva->is_active ? 'SI' : 'NO' }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('accounting.codici-iva.edit', $codiceIva) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-pencil"></i> Modifica
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Nessun codice IVA</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
