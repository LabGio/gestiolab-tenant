@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuovo Ordine</h1>
    <form action="{{ route('orders.store') }}" method="POST" id="orderForm">
        @csrf
        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="customer_name">Cliente</label>
                <select class="form-control" id="customer_name" name="customer_name" required>
                    <option value="">-- Seleziona un cliente --</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->company_name }}" {{ old('customer_name') == $customer->company_name ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2" id="orderNumberGroup">
                <label>Numero</label>
                <div id="predictedDisplay">
                    <input type="text" class="form-control" id="predictedOrderInput" name="order_number" value="{{ $nextOrderNumber ?? '' }}" readonly>
                </div>
                <div id="predictedSelectContainer" style="display:none">
                    <select id="predictedOrderSelect" name="order_number" class="form-control"></select>
                </div>
            </div>

            <div class="col-md-2">
                <label for="order_date">Data</label>
                <input type="text" class="form-control" id="order_date" name="order_date" value="{{ old('order_date', now()->toDateString()) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status">Stato</label>
                <select class="form-control" id="status" name="status" required>
                    <option value="pending" {{ old('status') == 'pending' ? 'selected' : '' }}>In Attesa</option>
                    <option value="processing" {{ old('status') == 'processing' ? 'selected' : '' }}>In Elaborazione</option>
                    <option value="shipped" {{ old('status') == 'shipped' ? 'selected' : '' }}>Spedito</option>
                    <option value="delivered" {{ old('status') == 'delivered' ? 'selected' : '' }}>Consegnato</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <div >

                <div class="d-flex justify-content-end align-items-baseline gap-3 flex-wrap" aria-live="polite">
                    <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total', 0), 2, ',', '.') }}</div>
                    <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total_with_vat', 0), 2, ',', '.') }}</div>
                </div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" readonly>
        </div>

        <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
            <div class="d-flex align-items-center gap-2">
                <h3 class="mb-0">Elementi Ordine</h3>
                <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('orders.index') }}" class="btn btn-secondary">Annulla</a>
                <button type="submit" class="btn btn-primary" style="font-weight:700;">Salva</button>
            </div>
        </div>

        <table class="table table-bordered align-middle" id="itemsTable">
            <thead>
                <tr>
                    <th>Elemento</th>
                    <th style="width:1%;white-space:nowrap;">Azioni</th>
                </tr>
            </thead>
            <tbody id="itemsBody">
                <!-- Items will be added here -->
            </tbody>
        </table>
        <datalist id="products">
            @foreach($products as $product)
                @if(!empty($product->sku))
                    <option value="{{ $product->sku }}">
                @endif
                <option value="{{ $product->name }}">
                @if(!empty($product->barcode))
                    <option value="{{ $product->barcode }}">
                @endif
                @if(isset($product->serials))
                    @foreach($product->serials as $serial)
                        @if(!empty($serial->serial_number))
                            <option value="{{ $serial->serial_number }}">
                        @endif
                    @endforeach
                @endif
            @endforeach
        </datalist>
        <datalist id="customers">
            @foreach($customers as $customer)
                <option value="{{ $customer->company_name }}">
            @endforeach
        </datalist>

        <div class="form-group">
            <label for="notes">Note</label>
            <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes') }}</textarea>
        </div>
    </form>
</div>
    @include('orders._form_scripts')
@endsection
