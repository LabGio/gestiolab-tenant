@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli DDT</h1>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'sent' => 'Inviato',
            'accepted' => 'Accettato',
            'rejected' => 'Rifiutato',
        ];
    @endphp
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">DDT {{ $ddt->ddt_number ? $ddt->ddt_number : $ddt->id }}</h5>
            <p class="card-text"><strong>Numero DDT:</strong> {{ $ddt->ddt_number }}</p>
            <p class="card-text"><strong>Cliente:</strong> {{ optional($ddt->customer)->company_name }}</p>
            <p class="card-text"><strong>Data:</strong> {{ $ddt->ddt_date ? $ddt->ddt_date->format('d/m/Y') : '' }}</p>
            <p class="card-text"><strong>Totale:</strong>
                <span class="order-total" style="display:inline-block; font-size:1.6rem; font-weight:800; color:#000;">€ {{ number_format($ddt->total, 2, ',', '.') }}</span>
            </p>
            <p class="card-text"><strong>Stato:</strong> {{ $status_it[$ddt->status] ?? $ddt->status }}</p>
        </div>
    </div>

    <h3 class="mt-4">Elementi DDT</h3>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Prodotto</th>
                <th>Quantità</th>
                <th>Prezzo</th>
                <th>Subtotale</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ddt->items as $item)
            <tr>
                <td>{{ optional($item->product)->name }}</td>
                <td>{{ $item->quantity }}</td>
                <td>€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td>€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <a href="{{ route('ddts.edit', $ddt) }}" class="btn btn-warning mt-3">Modifica DDT</a>
    <a href="{{ route('ddts.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
    <a href="{{ route('ddts.pdf', $ddt) }}" target="_blank" rel="noopener" class="btn btn-primary mt-3">Stampa PDF</a>
</div>
@endsection
