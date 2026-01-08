@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Ordine</h1>
    <form action="{{ route('orders.update', $order) }}" method="POST" id="orderForm">
        @csrf
        @method('PUT')
        <div class="form-group">
            <label for="customer_name">Cliente</label>
            <select class="form-control" id="customer_name" name="customer_name" required>
                <option value="">-- Seleziona un cliente --</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->company_name }}" {{ (old('customer_name', optional($order->customer)->company_name ?? '') == $customer->company_name) ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" id="orderNumberGroup">
            <label>Numero Ordine</label>
            <div id="predictedDisplay">
                <input type="text" class="form-control" id="predictedOrderInput" name="order_number" value="{{ old('order_number', $order->order_number ?? $nextOrderNumber ?? '') }}" readonly>
            </div>
            <div id="predictedSelectContainer" style="display:none">
                <select id="predictedOrderSelect" name="order_number" class="form-control"></select>
            </div>
        </div>
        <div class="form-group">
            <label for="order_date">Data Ordine</label>
            <input type="text" class="form-control" id="order_date" name="order_date" value="{{ old('order_date', $order->order_date ?? now()->toDateString()) }}" required>
        </div>
        <div class="form-group">
            <label for="status">Stato</label>
            <select class="form-control" id="status" name="status" required>
                <option value="pending" {{ (old('status', $order->status ?? '') == 'pending') ? 'selected' : '' }}>In Attesa</option>
                <option value="processing" {{ (old('status', $order->status ?? '') == 'processing') ? 'selected' : '' }}>In Elaborazione</option>
                <option value="shipped" {{ (old('status', $order->status ?? '') == 'shipped') ? 'selected' : '' }}>Spedito</option>
                <option value="delivered" {{ (old('status', $order->status ?? '') == 'delivered') ? 'selected' : '' }}>Consegnato</option>
            </select>
        </div>
        <div class="form-group">
            <label for="notes">Note</label>
            <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes', $order->notes ?? '') }}</textarea>
        </div>
        <div class="form-group">
            <div >

                <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;text-align:right;" aria-live="polite">€ {{ number_format(old('total', 0), 2, ',', '.') }}</div>
                <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.15rem;text-align:right;" aria-live="polite">€ {{ number_format(old('total_with_vat', $order->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) ?? 0), 2, ',', '.') }}</div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" value="{{ old('total', $order->total ?? '') }}" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" value="{{ old('total_with_vat', $order->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) ?? 0) }}" readonly>
        </div>

        <h3>Elementi Ordine</h3>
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
                @if(isset($order) && $order->items->count())
                    @foreach($order->items as $i => $item)
                        <tr>
                            <td>
                                <input type="text" class="form-control" name="items[{{ $i }}][product_name]" list="products" value="{{ old('items.'.$i.'.product_name', optional($item->product)->name ?? '') }}" required>
                            </td>
                            <td><input type="number" class="form-control" name="items[{{ $i }}][quantity]" value="{{ old('items.'.$i.'.quantity', $item->quantity) }}" required></td>
                            <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][price]" value="{{ old('items.'.$i.'.price', $item->price) }}" required></td>
                            <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][vat_rate]" value="{{ old('items.'.$i.'.vat_rate', $item->vat_rate ?? 22.00) }}"></td>
                            <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal]" value="{{ old('items.'.$i.'.subtotal', $item->subtotal) }}" required readonly></td>
                            <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal_with_vat]" value="{{ old('items.'.$i.'.subtotal_with_vat', round(($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2)) }}" readonly></td>
                            <td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest('tr').remove(); window.updateOrderTotal && window.updateOrderTotal();">Rimuovi</button></td>
                        </tr>
                    @endforeach
                @else
                    <!-- Items will be added here -->
                @endif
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
        <a href="{{ route('orders.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
    @include('orders._form_scripts')
@endsection
