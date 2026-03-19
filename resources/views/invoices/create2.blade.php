@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h1 class="mb-0">Nuova Fattura (Barcode)</h1>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('invoices.index') }}" class="btn btn-secondary">Indietro</a>
            <a href="{{ route('invoices.create') }}" class="btn btn-outline-secondary">Versione classica</a>
        </div>
    </div>

    <form method="POST" action="{{ route('invoices.store') }}" class="mt-3" id="invoiceForm" autocomplete="off">
        @csrf

        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="customer_name" class="form-label">Cliente</label>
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
                <label for="invoice_date" class="form-label">Data</label>
                <input type="text" id="invoice_date" name="invoice_date" class="form-control" value="{{ old('invoice_date', now()->format('Y-m-d')) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status" class="form-label">Stato</label>
                <select id="status" name="status" class="form-control" required>
                    <option value="draft" {{ (old('status', 'draft') == 'draft') ? 'selected' : '' }}>Bozza</option>
                    <option value="sent" {{ (old('status', 'draft') == 'sent') ? 'selected' : '' }}>Inviata</option>
                    <option value="paid" {{ (old('status', 'draft') == 'paid') ? 'selected' : '' }}>Pagata</option>
                </select>
            </div>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-md-6">
                <label for="shipping_address_id" class="form-label">Indirizzo spedizione</label>
                <select id="shipping_address_id" name="shipping_address_id" class="form-control" disabled>
                    <option value="">-- Seleziona prima un cliente --</option>
                </select>
            </div>
            <div class="col-md-6">
                <label for="payment_method_id" class="form-label">Modalità pagamento</label>
                <select id="payment_method_id" name="payment_method_id" class="form-control">
                    <option value="">-- Seleziona modalità pagamento --</option>
                    @foreach(($paymentMethods ?? collect()) as $paymentMethod)
                        <option value="{{ $paymentMethod->id }}" {{ (string) old('payment_method_id') === (string) $paymentMethod->id ? 'selected' : '' }}>{{ $paymentMethod->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="form-group">
            <div>
                <div class="d-flex justify-content-end align-items-baseline gap-3 flex-wrap" aria-live="polite">
                    <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">Totale netto: € {{ number_format(old('total', 0), 2, ',', '.') }}</div>
                    <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.25rem;white-space:nowrap;">Totale con IVA: € {{ number_format(old('total_with_vat', 0), 2, ',', '.') }}</div>
                </div>
            </div>
        </div>
        <input type="hidden" step="0.01" class="form-control" id="total" name="total" value="{{ old('total', 0) }}" readonly>
        <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" value="{{ old('total_with_vat', 0) }}" readonly>

        <hr class="my-4" />

        <div class="row g-3 align-items-end">
            <div class="col-md-7">
                <label for="barcode_scan" class="form-label" style="font-weight:700;">Barcode (scansiona qui)</label>
                <input
                    type="text"
                    inputmode="none"
                    id="barcode_scan"
                    class="form-control form-control-lg"
                    placeholder="Scansiona un barcode…"
                    aria-describedby="barcodeHelp"
                >
                <div id="barcodeHelp" class="form-text">Premi invio (lo scanner di solito lo fa automaticamente). Il focus può restare bloccato su questo campo.</div>
            </div>

            <div class="col-md-3">
                <div class="form-check mt-4">
                    <input class="form-check-input" type="checkbox" value="1" id="focus_lock" checked>
                    <label class="form-check-label" for="focus_lock">Blocca focus sul barcode</label>
                </div>
                <div class="form-text">Se devi selezionare cliente o scrivere note, disattivalo temporaneamente.</div>
            </div>

            <div class="col-md-2 d-flex align-items-end gap-2">
                <button type="button" id="clear_items" class="btn btn-outline-danger w-100">Svuota lista</button>
            </div>
        </div>

        <div id="barcode_error" class="alert alert-danger mt-3" style="display:none;"></div>

        <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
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

        <div class="form-group mt-3">
            <label class="form-label" for="notes">Note</label>
            <textarea id="notes" name="notes" class="form-control">{{ old('notes') }}</textarea>
        </div>

    </form>
</div>

@include('quotes._product_modal', ['modalId' => 'invoiceProductModal', 'modalFormId' => 'invoiceProductModalForm', 'modalErrorId' => 'invoiceProductModalError', 'modalSaveBtnId' => 'invoiceProductModalSaveBtn', 'modalTitle' => 'Nuovo Prodotto'])
@include('invoices._form_scripts')

<script src="{{ asset('js/invoices-create2-barcode.js') }}"></script>
@endsection
