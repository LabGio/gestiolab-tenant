@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Prodotto</h1>
    <form action="{{ route('products.update', $product) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label for="sku" class="form-label">SKU</label>
                <input type="text" class="form-control" id="sku" name="sku" value="{{ $product->sku }}" required>
            </div>
            <div class="col-md-3">
                <label for="barcode" class="form-label">Barcode</label>
                <input type="text" class="form-control" id="barcode" name="barcode" value="{{ $product->barcode }}">
            </div>
            <div class="col-md-6">
                <label for="name" class="form-label">Nome</label>
                <input type="text" class="form-control" id="name" name="name" value="{{ $product->name }}" required>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-12">
                <label for="description" class="form-label">Descrizione</label>
                <textarea class="form-control" id="description" name="description">{{ $product->description }}</textarea>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label for="cost_price" class="form-label">Prezzo di costo</label>
                <input type="number" step="0.01" class="form-control" id="cost_price" name="cost_price" value="{{ $product->cost_price }}">
            </div>
            <div class="col-md-3">
                <label for="selling_price" class="form-label">Prezzo di vendita</label>
                <input type="number" step="0.01" class="form-control" id="selling_price" name="selling_price" value="{{ $product->selling_price }}" required>
            </div>
            <div class="col-md-3">
                <label for="vat_rate" class="form-label">Aliquota IVA (%)</label>
                <input type="number" step="0.01" class="form-control" id="vat_rate" name="vat_rate" value="{{ $product->vat_rate }}">
            </div>
            <div class="col-md-3">
                <label for="stock" class="form-label">Stock</label>
                <input type="number" class="form-control" id="stock" name="stock" value="{{ $product->stock }}" required>
            </div>
        </div>

        <div class="row g-3 align-items-end">
            <div class="col-md-5">
                <label for="category_id" class="form-label">Categoria</label>
                <select name="category_id" id="category_id" class="form-select">
                    <option value="">-- Nessuna --</option>
                    @foreach($categories as $id => $name)
                        <option value="{{ $id }}" {{ $product->category_id == $id ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <input type="hidden" name="is_active" value="0">
                <div class="form-check mb-2">
                    <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1" {{ old('is_active', $product->is_active) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">Attivo</label>
                </div>
            </div>
            <div class="col-md-5 text-md-end">
                <button type="submit" class="btn btn-primary">Aggiorna</button>
                <a href="{{ route('products.index') }}" class="btn btn-secondary">Annulla</a>
            </div>
        </div>
    </form>
</div>
@endsection
