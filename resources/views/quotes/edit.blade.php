@extends($layoutView)

@section('content')
<div class="container">
    <h1>{{ $pageTitle }}</h1>
    @if(isset($salesCase))
        <div class="alert alert-light border">
            Pratica #{{ $salesCase->id }}: <strong>{{ $salesCase->title }}</strong><br>
            Cliente collegato: <strong>{{ $salesCase->customer?->company_name }}</strong>
        </div>
    @endif
    @if($quote->sales_case_id)
        <div class="alert alert-warning border">
            Stai partendo dalla versione <strong>v{{ $quote->version_number ?? 1 }}</strong>.
            Al salvataggio verra creata una nuova versione che diventera quella corrente della pratica.
        </div>
    @endif
    <form action="{{ $formAction }}" method="POST" id="quoteForm" data-unsaved-warning="true">
        @csrf
        @method($formMethod)
        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="customer_name">Cliente</label>
                @if($customerLocked ?? false)
                    <input type="text" class="form-control" value="{{ old('customer_name', $salesCase->customer?->company_name ?? optional($quote->customer)->company_name) }}" readonly>
                    <input type="hidden" id="customer_name" name="customer_name" value="{{ old('customer_name', $salesCase->customer?->company_name ?? optional($quote->customer)->company_name) }}">
                @else
                    <select class="form-control" id="customer_name" name="customer_name" required>
                        <option value="">-- Seleziona un cliente --</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->company_name }}" {{ old('customer_name', optional($quote->customer)->company_name) == $customer->company_name ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="col-md-2" id="quoteNumberGroup">
                <label>Numero</label>
                <div class="form-control">{{ $quote->quote_number ?: 'Alla conferma' }}</div>
            </div>

            <div class="col-md-2">
                <label for="quote_date">Data</label>
                <input type="text" class="form-control" id="quote_date" name="quote_date" value="{{ old('quote_date', $quote->quote_date ? $quote->quote_date->toDateString() : now()->toDateString()) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status">Stato</label>
                <select class="form-control" id="status" name="status" required>
                    <option value="draft" {{ old('status', $quote->status) == 'draft' ? 'selected' : '' }}>Bozza</option>
                    <option value="confirmed" {{ old('status', $quote->status) == 'confirmed' ? 'selected' : '' }}>Confermato</option>
                    <option value="sent" {{ old('status', $quote->status) == 'sent' ? 'selected' : '' }}>Inviato</option>
                    <option value="accepted" {{ old('status', $quote->status) == 'accepted' ? 'selected' : '' }}>Accettato</option>
                    <option value="rejected" {{ old('status', $quote->status) == 'rejected' ? 'selected' : '' }}>Rifiutato</option>
                    @if($quote->status === 'converted')
                    <option value="converted" {{ old('status', $quote->status) == 'converted' ? 'selected' : '' }}>Convertito in ordine</option>
                    @endif
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="notes">Note</label>
            <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes', $quote->notes ?? '') }}</textarea>
        </div>
        <div class="form-group">
            <div >

                <div class="d-flex justify-content-end align-items-baseline gap-3 flex-wrap" aria-live="polite">
                    <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total', $quote->total ?? 0), 2, ',', '.') }}</div>
                    <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total_with_vat', 0), 2, ',', '.') }}</div>
                </div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" value="{{ old('total', $quote->total ?? 0) }}" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" value="{{ old('total_with_vat', 0) }}" readonly>
        </div>

        <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
            <div class="d-flex align-items-center gap-2">
                <h3 class="mb-0">Elementi Preventivo</h3>
                <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>
                @if($allowProductCreation)
                    <button type="button" class="btn btn-outline-secondary" id="newProductBtn" data-bs-toggle="modal" data-bs-target="#quoteProductModal">Nuovo Prodotto</button>
                @endif
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ $cancelUrl }}" class="btn btn-secondary">Annulla</a>
                <button type="submit" class="btn btn-primary" style="font-weight:700;">{{ $submitLabel }}</button>
            </div>
        </div>
        <table class="table table-bordered align-middle" id="itemsTable">
            <colgroup>
                <col>
                <col style="width:1%;white-space:nowrap;">
            </colgroup>
            <tbody id="itemsBody">
                @foreach($quote->items as $i => $item)
                <tr class="quote-item-row-top border-bottom-0" data-item-index="{{ $i }}" style="border-top: 4px solid var(--bs-secondary) !important;">
                    <td>
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label class="form-label mb-1">Prodotto</label>
                                <select class="form-control quote-product-select" name="items[{{ $i }}][product_id]" required>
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
                        <button type="button" class="btn btn-danger btn-sm" onclick="window.removeQuoteItemRows && window.removeQuoteItemRows(this);">Rimuovi</button>
                    </td>
                </tr>
                <tr class="quote-item-row-bottom table-light border-top-0" data-item-index="{{ $i }}" style="border-bottom: 4px solid var(--bs-secondary) !important;">
                    <td colspan="2">
                        <div class="row g-2">
                            <div class="col-md-2">
                                <label class="form-label mb-1">Barcode</label>
                                <input type="text" class="form-control" name="items[{{ $i }}][barcode]" value="{{ old('items.'.$i.'.barcode', $item->barcode ?? ($item->product->barcode ?? '')) }}">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label mb-1">Prezzo</label>
                                <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][price]" value="{{ $item->price }}" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label mb-1">Quantità</label>
                                <input type="number" step="0.001" min="0.001" class="form-control" name="items[{{ $i }}][quantity]" value="{{ $item->quantity }}" required>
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
                                <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal]" value="{{ $item->subtotal }}" required readonly>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label mb-1">Subtotale (con IVA)</label>
                                <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal_with_vat]" value="{{ old('items.'.$i.'.subtotal_with_vat', round(($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2)) }}" readonly>
                            </div>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <datalist id="customers">
            @foreach($customers as $customer)
                <option value="{{ $customer->company_name }}">
            @endforeach
        </datalist>
</form>
</div>
    @if($allowProductCreation)
        @include('quotes._product_modal')
    @endif
    @include('quotes._form_scripts')
@endsection
