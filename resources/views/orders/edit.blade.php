@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Ordine</h1>
    <form action="{{ route('orders.update', $order) }}" method="POST" id="orderForm" data-unsaved-warning="true">
        @csrf
        @method('PUT')
        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="customer_name">Cliente</label>
                <select class="form-control" id="customer_name" name="customer_name" required>
                    <option value="">-- Seleziona un cliente --</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->company_name }}" {{ (old('customer_name', optional($order->customer)->company_name ?? '') == $customer->company_name) ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2" id="orderNumberGroup">
                <label>Numero</label>
                <div id="predictedDisplay">
                    <input type="text" class="form-control" id="predictedOrderInput" name="order_number" value="{{ old('order_number', $order->order_number ?? $nextOrderNumber ?? '') }}" readonly>
                </div>
                <div id="predictedSelectContainer" style="display:none">
                    <select id="predictedOrderSelect" name="order_number" class="form-control"></select>
                </div>
            </div>

            <div class="col-md-2">
                <label for="order_date">Data</label>
                <input type="text" class="form-control" id="order_date" name="order_date" value="{{ old('order_date', $order->order_date ?? now()->toDateString()) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status">Stato</label>
                <select class="form-control" id="status" name="status" required>
                    <option value="pending" {{ (old('status', $order->status ?? '') == 'pending') ? 'selected' : '' }}>In Attesa</option>
                    <option value="processing" {{ (old('status', $order->status ?? '') == 'processing') ? 'selected' : '' }}>In Elaborazione</option>
                    <option value="shipped" {{ (old('status', $order->status ?? '') == 'shipped') ? 'selected' : '' }}>Spedito</option>
                    <option value="delivered" {{ (old('status', $order->status ?? '') == 'delivered') ? 'selected' : '' }}>Consegnato</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <div >

                <div class="d-flex justify-content-end align-items-baseline gap-3 flex-wrap" aria-live="polite">
                    <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total', 0), 2, ',', '.') }}</div>
                    <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total_with_vat', $order->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) ?? 0), 2, ',', '.') }}</div>
                </div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" value="{{ old('total', $order->total ?? '') }}" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" value="{{ old('total_with_vat', $order->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) ?? 0) }}" readonly>
        </div>

        <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
            <div class="d-flex align-items-center gap-2">
                <h3 class="mb-0">Elementi Ordine</h3>
                <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>
                <button type="button" class="btn btn-outline-secondary" id="newProductBtn" data-bs-toggle="modal" data-bs-target="#orderProductModal">Nuovo Prodotto</button>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('orders.index') }}" class="btn btn-secondary">Annulla</a>
                <button type="submit" class="btn btn-primary" style="font-weight:700;">Aggiorna</button>
            </div>
        </div>

        <table class="table table-bordered align-middle" id="itemsTable">
            <colgroup>
                <col>
                <col style="width:1%;white-space:nowrap;">
            </colgroup>
            <tbody id="itemsBody">
                @if(isset($order) && $order->items->count())
                    @foreach($order->items as $i => $item)
                        <tr class="order-item-row-top border-bottom-0" data-item-index="{{ $i }}" style="border-top: 4px solid var(--bs-secondary) !important;">
                            <td>
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <label class="form-label mb-1">Prodotto</label>
                                        <select class="form-control order-product-select" name="items[{{ $i }}][product_id]" required>
                                            <option value="">-- Seleziona un prodotto --</option>
                                            @foreach($products as $product)
                                                <option value="{{ $product->id }}" data-name="{{ $product->name }}" {{ (string) old('items.'.$i.'.product_id', $item->product_id ?? ($item->product->id ?? '')) === (string) $product->id ? 'selected' : '' }}>
                                                    {{ $product->name }}@if(!empty($product->sku)) — {{ $product->sku }}@endif @if(!empty($product->barcode)) — {{ $product->barcode }}@endif
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">Codice Interno</label>
                                        <input type="text" class="form-control" name="items[{{ $i }}][sku]" value="{{ old('items.'.$i.'.sku', $item->sku ?? ($item->product->sku ?? '')) }}">
                                    </div>
                                    <div class="col-md-7">
                                        <label class="form-label mb-1">Descrizione</label>
                                        <input type="text" class="form-control" name="items[{{ $i }}][description]" value="{{ old('items.'.$i.'.description', $item->description ?? ($item->product->description ?? '')) }}">
                                    </div>
                                </div>
                            </td>
                            <td style="width:1%;white-space:nowrap;">
                                <button type="button" class="btn btn-danger btn-sm" onclick="window.removeOrderItemRows && window.removeOrderItemRows(this);">Rimuovi</button>
                            </td>
                        </tr>
                        <tr class="order-item-row-bottom table-light border-top-0" data-item-index="{{ $i }}" style="border-bottom: 4px solid var(--bs-secondary) !important;">
                            <td colspan="2">
                                <div class="row g-2">
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">Barcode</label>
                                        <input type="text" class="form-control" name="items[{{ $i }}][barcode]" value="{{ old('items.'.$i.'.barcode', $item->barcode ?? ($item->product->barcode ?? '')) }}">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">Prezzo</label>
                                        <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][price]" value="{{ old('items.'.$i.'.price', $item->price) }}" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">Quantità</label>
                                        <input type="number" step="0.001" min="0.001" class="form-control" name="items[{{ $i }}][quantity]" value="{{ old('items.'.$i.'.quantity', $item->quantity) }}" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">IVA (%)</label>
                                        @php($selectedVat = (float) old('items.'.$i.'.vat_rate', $item->vat_rate ?? 22.00))
                                        <select class="form-select" name="items[{{ $i }}][vat_rate]">
                                            @foreach($vatRates as $rate)
                                                @php($rateValue = (float) $rate)
                                                <option value="{{ $rateValue }}" {{ $selectedVat === $rateValue ? 'selected' : '' }}>{{ rtrim(rtrim(number_format($rateValue, 2, '.', ''), '0'), '.') }}%</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">Subtotale</label>
                                        <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal]" value="{{ old('items.'.$i.'.subtotal', $item->subtotal) }}" required readonly>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">Subtotale (con IVA)</label>
                                        <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal_with_vat]" value="{{ old('items.'.$i.'.subtotal_with_vat', round(($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2)) }}" readonly>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                @else
                    <!-- Items will be added here -->
                @endif
            </tbody>
        </table>
        <datalist id="customers">
            @foreach($customers as $customer)
                <option value="{{ $customer->company_name }}">
            @endforeach
        </datalist>

        <div class="form-group">
            <label for="notes">Note</label>
            <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes', $order->notes ?? '') }}</textarea>
        </div>
    </form>
</div>
    @include('quotes._product_modal', ['modalId' => 'orderProductModal', 'modalFormId' => 'orderProductModalForm', 'modalErrorId' => 'orderProductModalError', 'modalSaveBtnId' => 'orderProductModalSaveBtn', 'modalTitle' => 'Nuovo Prodotto'])
    @include('orders._form_scripts')
@endsection
