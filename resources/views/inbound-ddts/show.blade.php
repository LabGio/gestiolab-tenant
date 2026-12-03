@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettaglio DDT Carico {{ $inboundDdt->document_number }}</h1>

    <div class="card mb-3">
        <div class="card-body">
            <p><strong>Committente:</strong> {{ $inboundDdt->principalCustomer?->company_name }}</p>
            <p><strong>Data DDT committente:</strong> {{ optional($inboundDdt->document_date)->format('d/m/Y') }}</p>
            <p><strong>Stato:</strong> {{ $inboundDdt->status === 'completed' ? 'Completato' : 'Aperto' }}</p>
            <p class="mb-0"><strong>Note:</strong> {{ $inboundDdt->notes ?: '-' }}</p>
        </div>
    </div>

    <h5>Disponibilità per articolo</h5>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Articolo</th>
                <th>Caricato</th>
                <th>Scaricato</th>
                <th>Residuo</th>
            </tr>
        </thead>
        <tbody>
            @foreach($availability as $row)
                <tr>
                    <td>{{ $row['product_name'] }}</td>
                    <td>{{ number_format($row['loaded_quantity'], 3, ',', '.') }}</td>
                    <td>{{ number_format($row['unloaded_quantity'], 3, ',', '.') }}</td>
                    <td>{{ number_format($row['available_quantity'], 3, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h5 class="mt-4">DDT di scarico collegati</h5>
    <div class="d-flex flex-wrap gap-2">
        @forelse($inboundDdt->outboundDdts as $ddt)
            <a href="{{ route('ddts.show', $ddt) }}" class="btn btn-sm btn-outline-primary">
                {{ $ddt->ddt_number ?: ('#'.$ddt->id) }}
            </a>
        @empty
            <span class="text-muted">Nessun DDT di scarico collegato.</span>
        @endforelse
    </div>

    <a href="{{ route('inbound-ddts.index') }}" class="btn btn-secondary mt-3">Torna alla lista</a>
</div>
@endsection
