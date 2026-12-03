@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Preventivo</h1>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'confirmed' => 'Confermato',
            'sent' => 'Inviato',
            'accepted' => 'Accettato',
            'rejected' => 'Rifiutato',
        ];
    @endphp
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Preventivo {{ $quote->quote_number ?: ('bozza (ID ' . $quote->id . ')') }}</h5>
            <p class="card-text"><strong>Numero Preventivo:</strong> {{ $quote->quote_number }}</p>
            <p class="card-text"><strong>Cliente:</strong> {{ $quote->customer->company_name }}</p>
            <p class="card-text"><strong>Data:</strong> {{ $quote->quote_date ? $quote->quote_date->format('d/m/Y') : '' }}</p>
            <p class="card-text"><strong>Totale:</strong>
                <span class="quote-total" style="display:inline-block; font-size:1.6rem; font-weight:800; color:#000;">€ {{ number_format($quote->total, 2, ',', '.') }}</span>
            </p>
            <p class="card-text"><strong>Stato:</strong> {{ $status_it[$quote->status] ?? $quote->status }}</p>
            @if(!empty($quote->notes))
                <p class="card-text"><strong>Note:</strong> {!! nl2br(e($quote->notes)) !!}</p>
            @endif
        </div>
    </div>
    <h3 class="mt-4">Elementi del Preventivo</h3>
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
            @foreach($quote->items as $item)
            <tr>
                <td>{{ $item->product->name }}</td>
                <td>{{ $item->quantity }}</td>
                <td>€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td>€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <a href="{{ route('quotes.edit', $quote) }}" class="btn btn-warning mt-3">Modifica Preventivo</a>
    <a href="{{ route('quotes.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
    <a href="{{ route('quotes.pdf', $quote) }}" target="_blank" rel="noopener" class="btn btn-primary mt-3">Stampa PDF</a>
    <form action="{{ route('quotes.send_pdf_email', $quote) }}" method="POST" class="d-inline" onsubmit="return confirm('Inviare il PDF del preventivo al cliente via email?')">
        @csrf
        <button type="submit" class="btn btn-outline-primary mt-3">Invia PDF via email</button>
    </form>
</div>
@endsection
