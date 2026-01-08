@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Prodotto</h1>
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">{{ $product->name }}</h5>
                <p class="card-text"><strong>SKU:</strong> {{ $product->sku }}</p>
                <p class="card-text"><strong>Barcode:</strong> {{ $product->barcode }}</p>
                <p class="card-text"><strong>Descrizione:</strong> {{ $product->description }}</p>
                <p class="card-text"><strong>Prezzo di costo:</strong> € {{ number_format($product->cost_price ?? 0, 2, ',', '.') }}</p>
                <p class="card-text"><strong>Prezzo di vendita:</strong> <span class="order-total" style="font-size:1.15rem; font-weight:700; color:#000;">€ {{ number_format($product->selling_price, 2, ',', '.') }}</span></p>
                <p class="card-text"><strong>IVA:</strong> {{ $product->vat_rate }}%</p>
                <p class="card-text"><strong>Stock:</strong> {{ $product->stock }}</p>
                <p class="card-text"><strong>Attivo:</strong> {{ $product->is_active ? 'Sì' : 'No' }}</p>
        </div>
    </div>
    <a href="{{ route('products.edit', $product) }}" class="btn btn-warning mt-3">Modifica</a>
    <a href="{{ route('products.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
</div>
@endsection
