@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Fattura</h1>

    <form method="POST" action="{{ route('invoices.update', $invoice) }}" id="invoiceForm" data-unsaved-warning="true">
        @csrf
        @method('PUT')

        <div class="row g-3 align-items-end">
              <div class="col-md-6">
                <label for="customer_name">Cliente</label>
                <select id="customer_name" name="customer_name" class="form-control" required>
                    <option value="">-- Seleziona un cliente --</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->company_name }}" data-payment-method-id="{{ $customer->payment_method_id }}" {{ (old('customer_name', optional($invoice->customer)->company_name) == $customer->company_name) ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2" id="invoiceNumberGroup">
                <label for="predictedInvoiceInput">Numero</label>
                <div id="predictedDisplay">
                    <input type="text" class="form-control" id="predictedInvoiceInput" name="invoice_number" value="{{ old('invoice_number', $invoice->invoice_number ?? $nextInvoiceNumber ?? '') }}" readonly>
                </div>
                <div id="predictedSelectContainer" style="display:none">
                    <select id="predictedInvoiceSelect" name="invoice_number" class="form-control"></select>
                </div>
            </div>



            <div class="col-md-2">
                <label for="invoice_date">Data</label>
                <input type="text" id="invoice_date" name="invoice_date" class="form-control" value="{{ old('invoice_date', $invoice->invoice_date ?? now()->format('Y-m-d')) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status">Stato</label>
                <select class="form-control" id="status" name="status" required>
                @php
                    $invoiceStatuses = [
                        'draft' => 'Bozza',
                        'sent' => 'Inviata',
                        'paid' => 'Pagata',
                    ];
                    $currentInvoiceStatus = old('status', $invoice->status ?? 'draft');
                @endphp
                @if($currentInvoiceStatus && !array_key_exists($currentInvoiceStatus, $invoiceStatuses))
                    <option value="{{ $currentInvoiceStatus }}" selected>{{ $currentInvoiceStatus }}</option>
                @endif
                @foreach($invoiceStatuses as $code => $label)
                    <option value="{{ $code }}" {{ $currentInvoiceStatus == $code ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
                </select>
            </div>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-md-6">
                <label for="shipping_address_id">Indirizzo spedizione</label>
                <select id="shipping_address_id" name="shipping_address_id" class="form-control" disabled>
                    <option value="">Caricamento indirizzi...</option>
                </select>
            </div>
            <div class="col-md-6">
                <label for="payment_method_id">Modalità pagamento</label>
                <select id="payment_method_id" name="payment_method_id" class="form-control">
                    <option value="">-- Seleziona modalità pagamento --</option>
                    @foreach(($paymentMethods ?? collect()) as $paymentMethod)
                        <option value="{{ $paymentMethod->id }}" {{ (string) old('payment_method_id', $invoice->payment_method_id) === (string) $paymentMethod->id ? 'selected' : '' }}>{{ $paymentMethod->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="row g-3 mt-1 align-items-end">
            <div class="col-md-3">
                <div class="form-check mt-4">
                    <input class="form-check-input" type="checkbox" id="is_advance" name="is_advance" value="1" {{ old('is_advance', $invoice->is_advance) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_advance">Fattura d'acconto</label>
                </div>
            </div>
            <div class="col-md-3" id="advanceAmountGroup" style="display:none;">
                <label for="advance_amount">Importo acconto</label>
                <input type="number" step="0.01" min="0.01" class="form-control" id="advance_amount" name="advance_amount" value="{{ old('advance_amount', $invoice->advance_amount) }}">
            </div>
            <div class="col-md-3" id="finalInvoiceToggleGroup">
                <div class="form-check mt-4">
                    <input class="form-check-input" type="checkbox" id="is_final_invoice" name="is_final_invoice" value="1" {{ old('is_final_invoice', $invoice->advanceInvoices->isNotEmpty()) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_final_invoice">Fattura a saldo</label>
                </div>
            </div>
            <div class="col-md-3" id="finalResidualDisplay" style="display:none;">
                <label>Residuo da fatturare</label>
                <div class="form-control" id="residual_amount_display">€ 0,00</div>
            </div>
        </div>

        <div class="row g-3 mt-1" id="advanceInvoicesGroup" style="display:none;">
            <div class="col-md-12">
                <label for="advance_invoice_ids">Acconti da compensare</label>
                <select id="advance_invoice_ids" name="advance_invoice_ids[]" class="form-control" multiple>
                    @php
                        $selectedAdvanceIds = old('advance_invoice_ids', $invoice->advanceInvoices->pluck('id')->all());
                    @endphp
                    @foreach(($availableAdvanceInvoices ?? collect()) as $adv)
                        @php
                            $amount = (float) ($adv->advance_amount ?? $adv->total ?? 0);
                        @endphp
                        <option value="{{ $adv->id }}"
                            data-amount="{{ number_format($amount, 2, '.', '') }}"
                            data-customer-id="{{ $adv->customer_id }}"
                            {{ in_array($adv->id, $selectedAdvanceIds, false) ? 'selected' : '' }}>
                            {{ $adv->invoice_number ?: ('#'.$adv->id) }} — {{ optional($adv->customer)->company_name }} — € {{ number_format($amount, 2, ',', '.') }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="form-group">
            <div>
                <div class="d-flex justify-content-end align-items-baseline gap-3 flex-wrap" aria-live="polite">
                    <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total', $invoice->total ?? 0), 2, ',', '.') }}</div>
                    <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total_with_vat', isset($invoice) ? $invoice->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) : 0), 2, ',', '.') }}</div>
                </div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" value="{{ old('total', $invoice->total ?? '') }}" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" value="{{ old('total_with_vat', isset($invoice) ? $invoice->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) : 0) }}" readonly>
        </div>

        <div class="d-flex align-items-center justify-content-between mt-4 mb-2" id="itemsSectionHeader">
            <div class="d-flex align-items-center gap-2">
                <h3 class="mb-0">Elementi Fattura</h3>
                <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>
                <button type="button" class="btn btn-outline-secondary" id="newProductBtn" data-bs-toggle="modal" data-bs-target="#invoiceProductModal">Nuovo Prodotto</button>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('invoices.index') }}" class="btn btn-secondary">Annulla</a>
                <button class="btn btn-primary" style="font-weight:700;">Aggiorna</button>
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
                @if(isset($invoice) && $invoice->items->count())
                    @foreach($invoice->items as $i => $item)
                        <tr class="invoice-item-row-top border-bottom-0" data-item-index="{{ $i }}" style="border-top: 4px solid var(--bs-secondary) !important;">
                            <td>
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <label class="form-label mb-1">Prodotto</label>
                                        <select class="form-control invoice-product-select" name="items[{{ $i }}][product_id]" required>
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
                            <td>
                                <button type="button" class="btn btn-danger btn-sm" onclick="window.removeInvoiceItemRows && window.removeInvoiceItemRows(this);">Rimuovi</button>
                            </td>
                        </tr>
                        <tr class="invoice-item-row-bottom table-light border-top-0" data-item-index="{{ $i }}" style="border-bottom: 4px solid var(--bs-secondary) !important;">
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
                                    <div class="col-md-1">
                                        <label class="form-label mb-1">Q.tà</label>
                                        <input type="number" step="0.001" min="0.001" class="form-control" name="items[{{ $i }}][quantity]" value="{{ old('items.'.$i.'.quantity', $item->quantity) }}" required>
                                    </div>
                                    <div class="col-md-1">
                                        <label class="form-label mb-1">IVA</label>
                                        @php($selectedVat = (float) old('items.'.$i.'.vat_rate', $item->vat_rate ?? 22.00))
                                        <select class="form-select" name="items[{{ $i }}][vat_rate]">
                                            @foreach($vatRates as $rate)
                                                @php($rateValue = (float) $rate)
                                                <option value="{{ $rateValue }}" {{ $selectedVat === $rateValue ? 'selected' : '' }}>{{ rtrim(rtrim(number_format($rateValue, 2, '.', ''), '0'), '.') }}%</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">Codice IVA</label>
                                        @php($selectedCodiceIvaId = old('items.'.$i.'.codice_iva_id', $item->codice_iva_id))
                                        <select class="form-select" name="items[{{ $i }}][codice_iva_id]" data-vat-code-select>
                                            <option value="">—</option>
                                            @foreach(($codiciIva ?? collect()) as $codiceIva)
                                                <option value="{{ $codiceIva->id }}" data-rate="{{ $codiceIva->rate }}" data-nature="{{ $codiceIva->nature }}" {{ (string) $selectedCodiceIvaId === (string) $codiceIva->id ? 'selected' : '' }}>
                                                    {{ $codiceIva->code }} — {{ $codiceIva->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-2" data-nature-wrapper style="display: {{ $selectedVat === 0.0 ? '' : 'none' }};">
                                        <label class="form-label mb-1">Natura IVA</label>
                                        @php($selectedNatureId = old('items.'.$i.'.nature_id', $item->nature_id))
                                        <select class="form-select" name="items[{{ $i }}][nature_id]" {{ $selectedVat === 0.0 ? '' : 'disabled' }}>
                                            <option value="">-- Seleziona natura --</option>
                                            @foreach(($natures ?? collect()) as $nature)
                                                <option value="{{ $nature->id }}" title="{{ $nature->rif_legge }}" data-rif-legge="{{ $nature->rif_legge }}" {{ (string) $selectedNatureId === (string) $nature->id ? 'selected' : '' }}>
                                                    {{ $nature->nome }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">Subtotale</label>
                                        <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal]" value="{{ old('items.'.$i.'.subtotal', $item->subtotal) }}" required readonly>
                                    </div>
                                    <div class="col-md-1">
                                        <label class="form-label mb-1">Subtotale (con IVA)</label>
                                        <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal_with_vat]" value="{{ old('items.'.$i.'.subtotal_with_vat', round(($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2)) }}" readonly>
                                    </div>
                                    @if($item->serials->count())
                                        <div class="col-md-12">
                                            <label class="form-label mb-1">Serial number collegati</label>
                                            <div class="form-control-plaintext border rounded bg-white px-2 py-1">
                                                {{ $item->serials->pluck('serial_number')->implode(', ') }}
                                            </div>
                                        </div>
                                    @endif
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
            <label class="form-label" for="notes">Note</label>
            <textarea id="notes" name="notes" class="form-control">{{ old('notes', $invoice->notes ?? '') }}</textarea>
        </div>
    </form>
</div>
    @include('quotes._product_modal', ['modalId' => 'invoiceProductModal', 'modalFormId' => 'invoiceProductModalForm', 'modalErrorId' => 'invoiceProductModalError', 'modalSaveBtnId' => 'invoiceProductModalSaveBtn', 'modalTitle' => 'Nuovo Prodotto'])
    @include('invoices._form_scripts')

@endsection
