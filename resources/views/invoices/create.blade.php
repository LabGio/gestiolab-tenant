@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h1 class="mb-0">Nuova Fattura</h1>
        <a href="{{ route('invoices.create2') }}" class="btn btn-outline-primary">
            <i class="bi bi-upc-scan"></i> Passa a Barcode
        </a>
    </div>

    <form method="POST" action="{{ route('invoices.store') }}" id="invoiceForm" data-unsaved-warning="true">
        @csrf
        <div class="row g-3 align-items-end">
             <div class="col-md-6">
                <label for="customer_name">Cliente</label>
                <select id="customer_name" name="customer_name" class="form-control" required>
                    <option value="">-- Seleziona un cliente --</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->company_name }}" data-payment-method-id="{{ $customer->payment_method_id }}" {{ old('customer_name') == $customer->company_name ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2" id="invoiceNumberGroup">
                <label for="predictedInvoiceInput">Numero</label>
                <div id="predictedDisplay">
                    <input type="text" class="form-control" id="predictedInvoiceInput" name="invoice_number" value="{{ $nextInvoiceNumber ?? '' }}" readonly>
                </div>
                <div id="predictedSelectContainer" style="display:none">
                    <select id="predictedInvoiceSelect" name="invoice_number" class="form-control"></select>
                </div>
            </div>



            <div class="col-md-2">
                <label for="invoice_date">Data</label>
                <input type="text" id="invoice_date" name="invoice_date" class="form-control" value="{{ old('invoice_date', now()->format('Y-m-d')) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status">Stato</label>
                <select id="status" name="status" class="form-control" required>
                    <option value="draft" {{ (old('status', 'draft') == 'draft') ? 'selected' : '' }}>Bozza</option>
                    <option value="sent" {{ (old('status', 'draft') == 'sent') ? 'selected' : '' }}>Inviata</option>
                    <option value="paid" {{ (old('status', 'draft') == 'paid') ? 'selected' : '' }}>Pagata</option>
                </select>
            </div>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-md-6">
                <label for="shipping_address_id">Indirizzo spedizione</label>
                <select id="shipping_address_id" name="shipping_address_id" class="form-control" disabled>
                    <option value="">-- Seleziona prima un cliente --</option>
                </select>
            </div>
            <div class="col-md-6">
                <label for="payment_method_id">Modalità pagamento</label>
                <select id="payment_method_id" name="payment_method_id" class="form-control">
                    <option value="">-- Seleziona modalità pagamento --</option>
                    @foreach(($paymentMethods ?? collect()) as $paymentMethod)
                        <option value="{{ $paymentMethod->id }}" {{ (string) old('payment_method_id') === (string) $paymentMethod->id ? 'selected' : '' }}>{{ $paymentMethod->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="row g-3 mt-1 align-items-end">
            <div class="col-md-3">
                <div class="form-check mt-4">
                    <input class="form-check-input" type="checkbox" id="is_advance" name="is_advance" value="1" {{ old('is_advance') ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_advance">Fattura d'acconto</label>
                </div>
            </div>
            <div class="col-md-3" id="advanceAmountGroup" style="display:none;">
                <label for="advance_amount">Importo acconto</label>
                <input type="number" step="0.01" min="0.01" class="form-control" id="advance_amount" name="advance_amount" value="{{ old('advance_amount') }}">
            </div>
            <div class="col-md-3" id="finalInvoiceToggleGroup">
                <div class="form-check mt-4">
                    <input class="form-check-input" type="checkbox" id="is_final_invoice" name="is_final_invoice" value="1" {{ old('is_final_invoice') ? 'checked' : '' }}>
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
                    @foreach(($availableAdvanceInvoices ?? collect()) as $adv)
                        @php
                            $selectedAdvanceIds = old('advance_invoice_ids', []);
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
                    <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total', 0), 2, ',', '.') }}</div>
                    <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total_with_vat', 0), 2, ',', '.') }}</div>
                </div>
            </div>
        </div>
        <input type="hidden" step="0.01" class="form-control" id="total" name="total" readonly>
        <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" readonly>

        <div class="d-flex align-items-center justify-content-between mt-4 mb-2" id="itemsSectionHeader">
            <div class="d-flex align-items-center gap-2">
                <h3 class="mb-0">Elementi Fattura</h3>
                <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>
                <button type="button" class="btn btn-outline-secondary" id="newProductBtn" data-bs-toggle="modal" data-bs-target="#invoiceProductModal">Nuovo Prodotto</button>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('invoices.index') }}" class="btn btn-secondary">Annulla</a>
                <button class="btn btn-primary" style="font-weight:700;">Salva</button>
            </div>
        </div>

        <table class="table table-bordered align-middle" id="itemsTable">
            <tbody id="itemsBody">
                <!-- Items will be added here -->
            </tbody>
        </table>
        <datalist id="customers">
            @foreach($customers as $customer)
                <option value="{{ $customer->company_name }}">
            @endforeach
        </datalist>

        <div class="form-group">
            <label class="form-label" for="notes">Note</label>
            <textarea id="notes" name="notes" class="form-control">{{ old('notes') }}</textarea>
        </div>
    </form>
</div>
    @include('quotes._product_modal', ['modalId' => 'invoiceProductModal', 'modalFormId' => 'invoiceProductModalForm', 'modalErrorId' => 'invoiceProductModalError', 'modalSaveBtnId' => 'invoiceProductModalSaveBtn', 'modalTitle' => 'Nuovo Prodotto'])
    @include('invoices._form_scripts')

@endsection
