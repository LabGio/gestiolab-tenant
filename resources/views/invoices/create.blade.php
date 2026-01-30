@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuova Fattura</h1>

    <form method="POST" action="{{ route('invoices.store') }}">
        @csrf
        <div class="row g-3 align-items-end">
             <div class="col-md-6">
                <label for="customer_name">Cliente</label>
                <select id="customer_name" name="customer_name" class="form-control" required>
                    <option value="">-- Seleziona un cliente --</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->company_name }}" {{ old('customer_name') == $customer->company_name ? 'selected' : '' }}>{{ $customer->company_name }}</option>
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

        <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
            <div class="d-flex align-items-center gap-2">
                <h3 class="mb-0">Elementi Fattura</h3>
                <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('invoices.index') }}" class="btn btn-secondary">Annulla</a>
                <button class="btn btn-primary" style="font-weight:700;">Salva</button>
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
            <label class="form-label" for="notes">Note</label>
            <textarea id="notes" name="notes" class="form-control">{{ old('notes') }}</textarea>
        </div>
    </form>
</div>
    @include('invoices._form_scripts')

@endsection
