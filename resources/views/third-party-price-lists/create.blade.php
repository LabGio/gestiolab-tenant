@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuovo Listino Conto Terzi</h1>

    <form method="POST" action="{{ route('third-party-price-lists.store') }}" class="card card-body">
        @csrf
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Committente</label>
                <select name="principal_customer_id" class="form-control" required>
                    <option value="">Seleziona</option>
                    @foreach($principals as $principal)
                        <option value="{{ $principal->id }}" {{ old('principal_customer_id') == $principal->id ? 'selected' : '' }}>{{ $principal->company_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Articolo</label>
                <select name="product_id" class="form-control" required>
                    <option value="">Seleziona</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" {{ old('product_id') == $product->id ? 'selected' : '' }}>{{ $product->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Tipo lavorazione</label>
                <select name="processing_type_id" class="form-control">
                    <option value="">Generico (senza lavorazione)</option>
                    @foreach($processingTypes as $processingType)
                        <option value="{{ $processingType->id }}" {{ (string) old('processing_type_id') === (string) $processingType->id ? 'selected' : '' }}>
                            {{ $processingType->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Prezzo unitario</label>
                <input type="number" step="0.01" min="0" name="unit_price" class="form-control" value="{{ old('unit_price') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label">Valuta</label>
                <input type="text" maxlength="3" name="currency" class="form-control" value="{{ old('currency', 'EUR') }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Validità da</label>
                <input type="date" name="valid_from" class="form-control" value="{{ old('valid_from') }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Validità a</label>
                <input type="date" name="valid_to" class="form-control" value="{{ old('valid_to') }}">
            </div>
            <div class="col-md-12">
                <label class="form-label">Note</label>
                <textarea name="notes" class="form-control">{{ old('notes') }}</textarea>
            </div>
        </div>
        <div class="mt-3 d-flex gap-2">
            <button class="btn btn-primary">Salva</button>
            <a href="{{ route('third-party-price-lists.index') }}" class="btn btn-secondary">Annulla</a>
        </div>
    </form>
</div>
@endsection
