@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Ordine</h1>
    @php
        $status_it = [
            'pending' => 'In attesa',
            'processing' => 'In lavorazione',
            'shipped' => 'Spedito',
            'delivered' => 'Consegnato',
        ];
    @endphp
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Ordine {{ $order->order_number ? '#'.$order->order_number : '#'.$order->id }}</h5>
            <p class="card-text"><strong>Numero Ordine:</strong> {{ $order->order_number }}</p>
            <p class="card-text"><strong>Cliente:</strong> {{ $order->customer->company_name }}</p>
            <p class="card-text"><strong>Data Ordine:</strong> {{ $order->order_date ? $order->order_date->format('d/m/Y') : '' }}</p>
            <p class="card-text"><strong>Totale:</strong>
                <span class="order-total" style="display:inline-block; font-size:1.6rem; font-weight:800; color:#000;">€ {{ number_format($order->total, 2, ',', '.') }}</span>
            </p>
            <p class="card-text"><strong>Stato:</strong> {{ $status_it[$order->status] ?? $order->status }}</p>
            @if(!empty($order->notes))
                <p class="card-text"><strong>Note:</strong> {!! nl2br(e($order->notes)) !!}</p>
            @endif
        </div>
    </div>
    <h3 class="mt-4">Elementi dell'Ordine</h3>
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
            @foreach($order->items as $item)
            <tr>
                <td>{{ $item->product->name }}</td>
                <td>{{ $item->quantity }}</td>
                <td>€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td>€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <a href="{{ route('orders.edit', $order) }}" class="btn btn-warning mt-3">Modifica Ordine</a>
    <a href="{{ route('orders.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
    <a href="{{ route('orders.pdf', $order) }}" target="_blank" rel="noopener" class="btn btn-primary mt-3">Stampa PDF</a>
</div>
@endsection
