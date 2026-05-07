@extends($layoutView)

@section('content')
<div class="container">
    <h1>{{ $pageTitle }}</h1>
    @if(isset($salesCase))
        <div class="alert alert-light border">
            Pratica #{{ $salesCase->id }}: <strong>{{ $salesCase->title }}</strong><br>
            Cliente collegato: <strong>{{ $salesCase->customer?->company_name }}</strong>
        </div>
        <div class="alert alert-info border">
            Questo preventivo sara la versione iniziale collegata alla pratica.
        </div>
    @endif
    <form action="{{ $formAction }}" method="POST" id="quoteForm" data-unsaved-warning="true">
        @csrf
        @if($formMethod !== 'POST')
            @method($formMethod)
        @endif
        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="customer_name">Cliente</label>
                @if($customerLocked ?? false)
                    <input type="text" class="form-control" value="{{ old('customer_name', $salesCase->customer?->company_name) }}" readonly>
                    <input type="hidden" id="customer_name" name="customer_name" value="{{ old('customer_name', $salesCase->customer?->company_name) }}">
                @else
                    <select class="form-control" id="customer_name" name="customer_name" required>
                        <option value="">-- Seleziona un cliente --</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->company_name }}" {{ old('customer_name') == $customer->company_name ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="col-md-2" id="quoteNumberGroup">
                <label>Numero</label>
                <div id="predictedDisplay">
                    <input type="text" class="form-control" id="predictedQuoteInput" name="quote_number" value="{{ $nextQuoteNumber ?? '' }}" readonly>
                </div>
                <div id="predictedSelectContainer" style="display:none">
                    <select id="predictedQuoteSelect" name="quote_number" class="form-control"></select>
                </div>
            </div>

            <div class="col-md-2">
                <label for="quote_date">Data</label>
                <input type="text" class="form-control" id="quote_date" name="quote_date" value="{{ old('quote_date', now()->toDateString()) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status">Stato</label>
                <select class="form-control" id="status" name="status" required>
                    <option value="draft" {{ old('status', $quote->status) == 'draft' ? 'selected' : '' }}>Bozza</option>
                    <option value="sent" {{ old('status', $quote->status) == 'sent' ? 'selected' : '' }}>Inviato</option>
                    <option value="accepted" {{ old('status', $quote->status) == 'accepted' ? 'selected' : '' }}>Accettato</option>
                    <option value="rejected" {{ old('status', $quote->status) == 'rejected' ? 'selected' : '' }}>Rifiutato</option>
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
                    <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total', 0), 2, ',', '.') }}</div>
                    <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total_with_vat', 0), 2, ',', '.') }}</div>
                </div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" readonly>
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
            <tbody id="itemsBody">
                <!-- Items will be added here -->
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
