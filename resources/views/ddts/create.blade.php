@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuovo DDT</h1>
    <form method="POST" action="{{ route('ddts.store') }}" id="ddtForm" data-unsaved-warning="true">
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

            <div class="col-md-2" id="ddtNumberGroup">
                <label for="predictedDdtInput">Numero</label>
                <div id="predictedDisplay">
                    <input type="text" class="form-control" id="predictedDdtInput" name="ddt_number" value="{{ $nextDdtNumber ?? '' }}" readonly>
                </div>
                <div id="predictedSelectContainer" style="display:none">
                    <select id="predictedDdtSelect" name="ddt_number" class="form-control"></select>
                </div>
            </div>

            <div class="col-md-2">
                <label for="ddt_date">Data</label>
                <input type="text" id="ddt_date" name="ddt_date" class="form-control" value="{{ old('ddt_date', now()->format('Y-m-d')) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status">Stato</label>
                <select class="form-control" id="status" name="status" required>
                    <option value="draft" {{ old('status', 'draft') == 'draft' ? 'selected' : '' }}>Bozza</option>
                    <option value="sent" {{ old('status', 'draft') == 'sent' ? 'selected' : '' }}>Inviato</option>
                    <option value="delivered" {{ old('status', 'draft') == 'delivered' ? 'selected' : '' }}>Consegnato</option>
                </select>
            </div>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-md-6">
                <label for="shipping_address_id">Indirizzo di spedizione</label>
                <select id="shipping_address_id" name="shipping_address_id" class="form-control" disabled>
                    <option value="">-- Seleziona prima un cliente --</option>
                </select>
            </div>
            @if(config('features.third_party'))
            <div class="col-md-3">
                <label class="form-label d-block">Tipo DDT</label>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="ddt_type" id="ddt_type_normal" value="normal" {{ old('ddt_type', 'normal') === 'normal' ? 'checked' : '' }}>
                    <label class="form-check-label" for="ddt_type_normal">Normale</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="ddt_type" id="ddt_type_third_party" value="third_party_outbound" {{ old('ddt_type') === 'third_party_outbound' ? 'checked' : '' }}>
                    <label class="form-check-label" for="ddt_type_third_party">Scarico Conto Terzi</label>
                </div>
            </div>
            <div class="col-md-3 third-party-only" style="display:none;">
                <label for="principal_customer_id">Committente</label>
                <select id="principal_customer_id" name="principal_customer_id" class="form-control">
                    <option value="">-- Seleziona committente --</option>
                    @foreach($principalCustomers as $principal)
                        <option value="{{ $principal->id }}" {{ (string) old('principal_customer_id') === (string) $principal->id ? 'selected' : '' }}>{{ $principal->company_name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
        </div>

        @if(config('features.third_party'))
        <div class="row g-3 mt-1 third-party-only" style="display:none;">
            <div class="col-md-6">
                <label for="inbound_ddt_id">DDT Carico di riferimento</label>
                <select id="inbound_ddt_id" name="inbound_ddt_id" class="form-control">
                    <option value="">-- Seleziona DDT carico --</option>
                    @foreach($openInboundDdts as $inbound)
                        <option value="{{ $inbound->id }}" data-principal-id="{{ $inbound->principal_customer_id }}" {{ (string) old('inbound_ddt_id') === (string) $inbound->id ? 'selected' : '' }}>
                            {{ $inbound->document_number }} - {{ optional($inbound->document_date)->format('d/m/Y') }} - {{ $inbound->principalCustomer?->company_name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <small class="text-muted d-block mt-4" id="thirdPartyAvailabilityHint">Seleziona un DDT carico per vedere le disponibilità residue.</small>
            </div>
        </div>
        @endif

        <div class="row g-3 mt-1">
            <div class="col-md-2">
                <label for="packages_count">N. colli</label>
                <input type="number" min="0" id="packages_count" name="packages_count" class="form-control" value="{{ old('packages_count') }}">
            </div>
            <div class="col-md-3">
                <label for="goods_appearance">Aspetto beni</label>
                <select id="goods_appearance" name="goods_appearance" class="form-control">
                    <option value="">-- Seleziona aspetto beni --</option>
                    @foreach(($goodsAppearanceOptions ?? collect()) as $option)
                        <option value="{{ $option }}" {{ old('goods_appearance') === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="transportation_method">Mezzo di trasporto</label>
                <select id="transportation_method" name="transportation_method" class="form-control">
                    <option value="">-- Seleziona mezzo --</option>
                    @foreach(($transportationMethodOptions ?? collect()) as $option)
                        <option value="{{ $option }}" {{ old('transportation_method') === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="freight_type">Porto</label>
                <select id="freight_type" name="freight_type" class="form-control">
                    <option value="">-- Seleziona porto --</option>
                    @foreach(($freightTypeOptions ?? collect()) as $option)
                        <option value="{{ $option }}" {{ old('freight_type') === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="reason">Causale</label>
                <select id="reason" name="reason" class="form-control">
                    <option value="">-- Seleziona causale --</option>
                    @foreach(($reasonOptions ?? collect()) as $option)
                        <option value="{{ $option }}" {{ old('reason') === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label for="driver_signature">Firma Conducente</label>
                <input type="text" id="driver_signature" name="driver_signature" class="form-control mb-2" value="{{ old('driver_signature') }}" placeholder="Nome firmatario conducente">
                <div class="border rounded bg-white ddt-signature-pad" data-signature-role="driver" style="touch-action:none;">
                    <canvas id="driver_signature_canvas" style="width:100%; height:160px; display:block;"></canvas>
                </div>
                <input type="hidden" name="driver_signature_data" id="driver_signature_data" value="{{ old('driver_signature_data') }}">
                <input type="hidden" name="driver_signature_clear" id="driver_signature_clear" value="0">
                <div class="d-flex gap-2 mt-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="driver_signature_clear_btn">Pulisci firma</button>
                </div>
                <div class="form-text">Firma con dito o pennino.</div>
            </div>
            <div class="col-md-6">
                <label for="recipient_signature">Firma destinatario</label>
                <input type="text" id="recipient_signature" name="recipient_signature" class="form-control mb-2" value="{{ old('recipient_signature') }}" placeholder="Nome firmatario destinatario">
                <div class="border rounded bg-white ddt-signature-pad" data-signature-role="recipient" style="touch-action:none;">
                    <canvas id="recipient_signature_canvas" style="width:100%; height:160px; display:block;"></canvas>
                </div>
                <input type="hidden" name="recipient_signature_data" id="recipient_signature_data" value="{{ old('recipient_signature_data') }}">
                <input type="hidden" name="recipient_signature_clear" id="recipient_signature_clear" value="0">
                <div class="d-flex gap-2 mt-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="recipient_signature_clear_btn">Pulisci firma</button>
                </div>
                <div class="form-text">Firma con dito o pennino.</div>
            </div>
        </div>

        <div class="form-group">
            <div>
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
                <h3 class="mb-0">Elementi DDT</h3>
                <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>
                <button type="button" class="btn btn-outline-secondary" id="newProductBtn" data-bs-toggle="modal" data-bs-target="#ddtProductModal">Nuovo Prodotto</button>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('ddts.index') }}" class="btn btn-secondary">Annulla</a>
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
    @include('quotes._product_modal', ['modalId' => 'ddtProductModal', 'modalFormId' => 'ddtProductModalForm', 'modalErrorId' => 'ddtProductModalError', 'modalSaveBtnId' => 'ddtProductModalSaveBtn', 'modalTitle' => 'Nuovo Prodotto'])
    @include('ddts._form_scripts')

@endsection
