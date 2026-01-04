@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Ordine</h1>
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Ordine {{ $order->order_number ? '#'.$order->order_number : '#'.$order->id }}</h5>
            <p class="card-text"><strong>Numero Ordine:</strong> {{ $order->order_number }}</p>
            <p class="card-text"><strong>Cliente:</strong> {{ $order->customer->name }}</p>
            <p class="card-text"><strong>Data Ordine:</strong> {{ $order->order_date }}</p>
            <p class="card-text"><strong>Totale:</strong> {{ $order->total }}</p>
            <p class="card-text"><strong>Stato:</strong> {{ $order->status }}</p>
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
                <td>{{ $item->price }}</td>
                <td>{{ $item->subtotal }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <a href="{{ route('orders.edit', $order) }}" class="btn btn-warning mt-3">Modifica Ordine</a>
    <a href="{{ route('orders.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
</div>
@endsection
