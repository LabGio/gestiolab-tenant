@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuova Fattura</h1>

    <form method="POST" action="{{ route('invoices.store') }}">
        @csrf
        <div class="form-group" id="invoiceNumberGroup">
            <label>Numero</label>
            <div id="predictedDisplay">
                <input type="text" class="form-control" id="predictedInvoiceInput" name="invoice_number" value="{{ $nextInvoiceNumber ?? '' }}" readonly>
            </div>
            <div id="predictedSelectContainer" style="display:none">
                <select id="predictedInvoiceSelect" name="invoice_number" class="form-control"></select>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Cliente</label>
            <select name="customer_name" class="form-control" required>
                <option value="">-- Seleziona un cliente --</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->company_name }}" {{ old('customer_name') == $customer->company_name ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                @endforeach
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Data</label>
            <input type="text" id="invoice_date" name="invoice_date" class="form-control" value="{{ old('invoice_date', now()->format('Y-m-d')) }}" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Stato</label>
            <select name="status" class="form-control" required>
                <option value="draft" {{ (old('status', 'draft') == 'draft') ? 'selected' : '' }}>Bozza</option>
                <option value="sent" {{ (old('status', 'draft') == 'sent') ? 'selected' : '' }}>Inviato</option>
                <option value="accepted" {{ (old('status', 'draft') == 'accepted') ? 'selected' : '' }}>Accettato</option>
                <option value="rejected" {{ (old('status', 'draft') == 'rejected') ? 'selected' : '' }}>Rifiutato</option>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Note</label>
            <textarea name="notes" class="form-control">{{ old('notes') }}</textarea>
        </div>

        <div class="mb-3">
            <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;text-align:right;">€ {{ number_format(old('total', 0), 2, ',', '.') }}</div>
            <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.15rem;text-align:right;">€ {{ number_format(old('total_with_vat', 0), 2, ',', '.') }}</div>
        </div>
        <input type="hidden" step="0.01" class="form-control" id="total" name="total" readonly>
        <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" readonly>

        <h3>Elementi Fattura</h3>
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
                <!-- Items will be added here -->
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

        <button class="btn btn-primary">Salva</button>
        <a href="{{ route('invoices.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
    @include('invoices._form_scripts')

@endsection
