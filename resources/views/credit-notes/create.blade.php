@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuova Nota di Credito</h1>

    @if(isset($invoice))
        <div class="alert alert-info d-flex justify-content-between align-items-center">
            <div>
                Creazione da fattura <strong>{{ $invoice->invoice_number ?: ('#' . $invoice->id) }}</strong>
            </div>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('invoices.show', $invoice) }}">
                Apri fattura
            </a>
        </div>
    @endif

    <form action="{{ route('credit-notes.store') }}" method="POST" id="quoteForm">
        @csrf

        <input type="hidden" name="invoice_id" value="{{ old('invoice_id', isset($invoice) ? $invoice->id : '') }}">

        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="customer_name">Cliente</label>
                <select class="form-control" id="customer_name" name="customer_name" required>
                    <option value="">-- Seleziona un cliente --</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->company_name }}" {{ old('customer_name', $prefillCustomerName ?? null) == $customer->company_name ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2" id="quoteNumberGroup">
                <label>Numero</label>
                <div id="predictedDisplay">
                    <input type="text" class="form-control" id="predictedQuoteInput" name="quote_number" value="{{ $nextCreditNoteNumber ?? '' }}" readonly>
                </div>
                <div id="predictedSelectContainer" style="display:none">
                    <select id="predictedQuoteSelect" name="quote_number" class="form-control"></select>
                </div>
            </div>

            <div class="col-md-2">
                <label for="quote_date">Data</label>
                <input type="text" class="form-control" id="quote_date" name="quote_date" value="{{ old('quote_date', $defaultDate ?? now()->toDateString()) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status">Stato</label>
                <select class="form-control" id="status" name="status" required>
                    <option value="draft" {{ old('status', 'draft') == 'draft' ? 'selected' : '' }}>Bozza</option>
                    <option value="issued" {{ old('status') == 'issued' ? 'selected' : '' }}>Emessa</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="notes">Note</label>
            <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes', $prefillNotes ?? '') }}</textarea>
        </div>

        <fieldset class="border rounded p-3 mt-3">
            <legend class="float-none w-auto px-2 fs-6">Dati rimborso (facoltativi)</legend>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="refund_method" class="form-label">Modalità rimborso</label>
                    <input type="text" class="form-control" id="refund_method" name="refund_method" maxlength="100" value="{{ old('refund_method') }}">
                </div>
                <div class="col-md-4">
                    <label for="refund_date" class="form-label">Data rimborso</label>
                    <input type="date" class="form-control" id="refund_date" name="refund_date" value="{{ old('refund_date') }}">
                </div>
                <div class="col-md-4">
                    <label for="refund_reference" class="form-label">Riferimento rimborso</label>
                    <input type="text" class="form-control" id="refund_reference" name="refund_reference" maxlength="255" value="{{ old('refund_reference') }}">
                </div>
            </div>
        </fieldset>

        <div class="form-group">
            <div>
                <div class="d-flex justify-content-end align-items-baseline gap-3 flex-wrap" aria-live="polite">
                    <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total', $prefillTotal ?? 0), 2, ',', '.') }}</div>
                    <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total_with_vat', $prefillTotalWithVat ?? 0), 2, ',', '.') }}</div>
                </div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" value="{{ old('total', $prefillTotal ?? 0) }}" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" value="{{ old('total_with_vat', $prefillTotalWithVat ?? 0) }}" readonly>
        </div>

        <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
            <div class="d-flex align-items-center gap-2">
                <h3 class="mb-0">Elementi</h3>
                <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>
                <button type="button" class="btn btn-outline-secondary" id="newProductBtn" data-bs-toggle="modal" data-bs-target="#quoteProductModal">Nuovo Prodotto</button>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('credit-notes.index') }}" class="btn btn-secondary">Annulla</a>
                <button type="submit" class="btn btn-primary" style="font-weight:700;">Salva</button>
            </div>
        </div>

        <table class="table table-bordered align-middle" id="itemsTable">
            <tbody id="itemsBody">
                @if(isset($prefillItems) && $prefillItems->count())
                    @foreach($prefillItems as $i => $item)
                    <tr class="quote-item-row-top border-bottom-0" data-item-index="{{ $i }}" style="border-top: 4px solid var(--bs-secondary) !important;">
                        <td>
                            <div class="row g-2">
                                <div class="col-md-3">
                                    <label class="form-label mb-1">Prodotto</label>
                                    <select class="form-control quote-product-select" name="items[{{ $i }}][product_id]" required>
                                        <option value="">-- Seleziona un prodotto --</option>
                                        @foreach($products as $product)
                                            <option value="{{ $product->id }}" data-name="{{ $product->name }}" {{ (string) old('items.'.$i.'.product_id', $item->product_id ?? '') === (string) $product->id ? 'selected' : '' }}>
                                                {{ $product->name }}@if(!empty($product->sku)) — {{ $product->sku }}@endif @if(!empty($product->barcode)) — {{ $product->barcode }}@endif
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1">Codice Interno</label>
                                    <input type="text" class="form-control" name="items[{{ $i }}][sku]" value="{{ old('items.'.$i.'.sku', $item->sku ?? optional($item->product)->sku ?? '') }}">
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label mb-1">Descrizione</label>
                                    <input type="text" class="form-control" name="items[{{ $i }}][description]" value="{{ old('items.'.$i.'.description', $item->description ?? optional($item->product)->description ?? '') }}">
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
                                    <input type="text" class="form-control" name="items[{{ $i }}][barcode]" value="{{ old('items.'.$i.'.barcode', $item->barcode ?? optional($item->product)->barcode ?? '') }}">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1">Prezzo</label>
                                    <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][price]" value="{{ old('items.'.$i.'.price', $item->price ?? 0) }}" required>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1">Quantità</label>
                                    <input type="number" step="0.001" min="0.001" class="form-control" name="items[{{ $i }}][quantity]" value="{{ old('items.'.$i.'.quantity', $item->quantity ?? 1) }}" required>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1">IVA (%)</label>
                                    @php
                                        $selectedVat = (float) old(
                                            'items.'.$i.'.vat_rate',
                                            $item->vat_rate ?? optional($item->product)->vat_rate ?? 0
                                        );
                                    @endphp
                                    <select class="form-select" name="items[{{ $i }}][vat_rate]">
                                        @foreach($vatRates as $rate)
                                            @php
                                                $rateValue = (float) $rate;
                                            @endphp
                                            <option value="{{ $rateValue }}" {{ $selectedVat === $rateValue ? 'selected' : '' }}>{{ rtrim(rtrim(number_format($rateValue, 2, '.', ''), '0'), '.') }}%</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1">Subtotale</label>
                                    <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal]" value="{{ old('items.'.$i.'.subtotal', $item->subtotal ?? 0) }}" required readonly>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label mb-1">Subtotale (con IVA)</label>
                                    @php
                                        $srBase = (float) old('items.'.$i.'.subtotal', $item->subtotal ?? 0);
                                        $srVat = (float) old('items.'.$i.'.vat_rate', $item->vat_rate ?? optional($item->product)->vat_rate ?? 0);
                                        $srWithVat = $srBase * (1 + ($srVat / 100));
                                    @endphp
                                    <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal_with_vat]" value="{{ number_format($srWithVat, 2, '.', '') }}" readonly>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                @endif
            </tbody>
        </table>
    </form>
</div>

@include('quotes._product_modal')
@include('credit-notes._form_scripts')
@endsection
