@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Preventivo</h1>
    <form action="{{ route('quotes.update', $quote) }}" method="POST" id="quoteForm">
        @csrf
        @method('PUT')
        <div class="form-group">
            <label for="customer_name">Cliente</label>
            <select class="form-control" id="customer_name" name="customer_name" required>
                <option value="">-- Seleziona un cliente --</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->company_name }}" @if(optional($quote->customer)->company_name == $customer->company_name) selected @endif>{{ $customer->company_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" id="quoteNumberGroup">
            <label>Numero Preventivo</label>
            <div id="predictedDisplay">
                <input type="text" class="form-control" id="predictedQuoteInput" name="quote_number" value="{{ old('quote_number', $quote->quote_number ?? '') }}" readonly>
            </div>
            <div id="predictedSelectContainer" style="display:none">
                <select id="predictedQuoteSelect" name="quote_number" class="form-control"></select>
            </div>
        </div>
        <div class="form-group">
            <label for="quote_date">Data Preventivo</label>
            <input type="text" class="form-control" id="quote_date" name="quote_date" value="{{ old('quote_date', $quote->quote_date ? $quote->quote_date->toDateString() : now()->toDateString()) }}" required>
        </div>
        <div class="form-group">
            <label for="status">Stato</label>
            <select class="form-control" id="status" name="status" required>
                <option value="draft" {{ old('status', $quote->status) == 'draft' ? 'selected' : '' }}>Bozza</option>
                <option value="sent" {{ old('status', $quote->status) == 'sent' ? 'selected' : '' }}>Inviato</option>
                <option value="accepted" {{ old('status', $quote->status) == 'accepted' ? 'selected' : '' }}>Accettato</option>
                <option value="rejected" {{ old('status', $quote->status) == 'rejected' ? 'selected' : '' }}>Rifiutato</option>
            </select>
        </div>
        <div class="form-group">
            <label for="notes">Note</label>
            <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes', $quote->notes ?? '') }}</textarea>
        </div>
        <div class="form-group">
            <div >

                <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;text-align:right;" aria-live="polite">€ {{ number_format(old('total', $quote->total ?? 0), 2, ',', '.') }}</div>
                <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.15rem;text-align:right;" aria-live="polite">€ {{ number_format(old('total_with_vat', 0), 2, ',', '.') }}</div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" value="{{ old('total', $quote->total ?? 0) }}" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" value="{{ old('total_with_vat', 0) }}" readonly>
        </div>

        <h3>Elementi Preventivo</h3>
        <table class="table table-bordered" id="itemsTable">
            <thead>
                <tr>
                    <th>Prodotto</th>
                    <th>Quantità</th>
                    <th>Prezzo</th>
                    <th>IVA (%)</th>
                    <th>Subtotale</th>
                    <th>Subtotale (con IVA)</th>
                    <th>Azioni</th>
                </tr>
            </thead>
            <tbody id="itemsBody">
                @foreach($quote->items as $i => $item)
                <tr>
                    <td>
                        <input type="text" class="form-control" name="items[{{ $i }}][product_name]" list="products" value="{{ $item->product->name ?? '' }}" required>
                    </td>
                    <td><input type="number" class="form-control" name="items[{{ $i }}][quantity]" value="{{ $item->quantity }}" required></td>
                    <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][price]" value="{{ $item->price }}" required></td>
                    <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][vat_rate]" value="{{ $item->vat_rate ?? 22.00 }}"></td>
                    <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal]" value="{{ $item->subtotal }}" required readonly></td>
                    <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal_with_vat]" value="{{ old('items.'.$i.'.subtotal_with_vat', round(($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2)) }}" readonly></td>
                    <td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest('tr').remove(); window.updateQuoteTotal && window.updateQuoteTotal();">Rimuovi</button></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <datalist id="products">
            @foreach($products as $product)
                <option value="{{ $product->name }}">
            @endforeach
        </datalist>
        <datalist id="customers">
            @foreach($customers as $customer)
                <option value="{{ $customer->company_name }}">
            @endforeach
        </datalist>
        <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>

        <br><br>
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="{{ route('quotes.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
    @include('quotes._form_scripts')
@endsection
