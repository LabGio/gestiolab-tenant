@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Aggiungi Prodotto</h1>
    <form action="{{ route('products.store') }}" method="POST">
        @csrf
        <div class="form-group">
            <label for="sku">SKU</label>
            <input type="text" class="form-control" id="sku" name="sku" required>
        </div>
        <div class="form-group">
            <label for="barcode">Barcode</label>
            <input type="text" class="form-control" id="barcode" name="barcode">
        </div>
        <div class="form-group">
            <label for="name">Nome</label>
            <input type="text" class="form-control" id="name" name="name" required>
        </div>
        <div class="form-group">
            <label for="description">Descrizione</label>
            <textarea class="form-control" id="description" name="description"></textarea>
        </div>
        <div class="form-group">
            <label for="cost_price">Prezzo di costo</label>
            <input type="number" step="0.01" class="form-control" id="cost_price" name="cost_price">
        </div>
        <div class="form-group">
            <label for="selling_price">Prezzo di vendita</label>
            <input type="number" step="0.01" class="form-control" id="selling_price" name="selling_price" required>
        </div>
        <div class="form-group">
            <label for="vat_rate">Aliquota IVA (%)</label>
            <input type="number" step="0.01" class="form-control" id="vat_rate" name="vat_rate" value="22.00">
        </div>
        <div class="form-group">
            <label for="category_id">Categoria</label>
            <select name="category_id" id="category_id" class="form-select">
                <option value="">-- Nessuna --</option>
                @foreach($categories as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-check mb-3">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1" {{ old('is_active', 1) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_active">Attivo</label>
        </div>
        <div class="form-group">
            <label for="stock">Stock</label>
            <input type="number" class="form-control" id="stock" name="stock" required>
        </div>
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="{{ route('products.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection
