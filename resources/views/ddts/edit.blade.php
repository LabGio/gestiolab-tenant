@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica DDT</h1>
    <form method="POST" action="{{ route('ddts.update', $ddt) }}" id="ddtForm" data-unsaved-warning="true">
        @csrf
        @method('PUT')

        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="customer_name">Cliente</label>
                <select id="customer_name" name="customer_name" class="form-control" required>
                    <option value="">-- Seleziona un cliente --</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->company_name }}" {{ (old('customer_name', optional($ddt->customer)->company_name) == $customer->company_name) ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2" id="ddtNumberGroup">
                <label for="predictedDdtInput">Numero</label>
                <div id="predictedDisplay">
                    <input type="text" class="form-control" id="predictedDdtInput" name="ddt_number" value="{{ old('ddt_number', $ddt->ddt_number ?? $nextDdtNumber ?? '') }}" readonly>
                </div>
                <div id="predictedSelectContainer" style="display:none">
                    <select id="predictedDdtSelect" name="ddt_number" class="form-control"></select>
                </div>
            </div>

            <div class="col-md-2">
                <label for="ddt_date">Data</label>
                <input type="text" id="ddt_date" name="ddt_date" class="form-control" value="{{ old('ddt_date', $ddt->ddt_date ?? now()->format('Y-m-d')) }}" required>
            </div>

            <div class="col-md-2">
                <label for="status">Stato</label>
                <select class="form-control" id="status" name="status" required>
                @php
                    $ddtStatuses = [
                        'draft' => 'Bozza',
                        'sent' => 'Inviato',
                        'delivered' => 'Consegnato',
                    ];
                    $currentDdtStatus = old('status', $ddt->status ?? 'draft');
                @endphp
                @if($currentDdtStatus && !array_key_exists($currentDdtStatus, $ddtStatuses))
                    <option value="{{ $currentDdtStatus }}" selected>{{ $currentDdtStatus }}</option>
                @endif
                @foreach($ddtStatuses as $code => $label)
                    <option value="{{ $code }}" {{ $currentDdtStatus == $code ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
                </select>
            </div>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-md-6">
                <label for="shipping_address_id">Indirizzo di spedizione</label>
                <select id="shipping_address_id" name="shipping_address_id" class="form-control" disabled>
                    <option value="">Caricamento indirizzi...</option>
                </select>
            </div>
            @if(config('features.third_party'))
            <div class="col-md-3">
                <label class="form-label d-block">Tipo DDT</label>
                @php $ddtTypeValue = old('ddt_type', $ddt->ddt_type ?? 'normal'); @endphp
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="ddt_type" id="ddt_type_normal" value="normal" {{ $ddtTypeValue === 'normal' ? 'checked' : '' }}>
                    <label class="form-check-label" for="ddt_type_normal">Normale</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="ddt_type" id="ddt_type_third_party" value="third_party_outbound" {{ $ddtTypeValue === 'third_party_outbound' ? 'checked' : '' }}>
                    <label class="form-check-label" for="ddt_type_third_party">Scarico Conto Terzi</label>
                </div>
            </div>
            <div class="col-md-3 third-party-only" style="display:none;">
                <label for="principal_customer_id">Committente</label>
                <select id="principal_customer_id" name="principal_customer_id" class="form-control">
                    <option value="">-- Seleziona committente --</option>
                    @foreach($principalCustomers as $principal)
                        <option value="{{ $principal->id }}" {{ (string) old('principal_customer_id', $ddt->principal_customer_id) === (string) $principal->id ? 'selected' : '' }}>{{ $principal->company_name }}</option>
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
                        <option value="{{ $inbound->id }}" data-principal-id="{{ $inbound->principal_customer_id }}" {{ (string) old('inbound_ddt_id', $ddt->inbound_ddt_id) === (string) $inbound->id ? 'selected' : '' }}>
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
                <input type="number" min="0" id="packages_count" name="packages_count" class="form-control" value="{{ old('packages_count', $ddt->packages_count) }}">
            </div>
            <div class="col-md-3">
                <label for="goods_appearance">Aspetto beni</label>
                <select id="goods_appearance" name="goods_appearance" class="form-control">
                    <option value="">-- Seleziona aspetto beni --</option>
                    @foreach(($goodsAppearanceOptions ?? collect()) as $option)
                        <option value="{{ $option }}" {{ old('goods_appearance', $ddt->goods_appearance) === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="transportation_method">Mezzo di trasporto</label>
                <select id="transportation_method" name="transportation_method" class="form-control">
                    <option value="">-- Seleziona mezzo --</option>
                    @foreach(($transportationMethodOptions ?? collect()) as $option)
                        <option value="{{ $option }}" {{ old('transportation_method', $ddt->transportation_method) === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="freight_type">Porto</label>
                <select id="freight_type" name="freight_type" class="form-control">
                    <option value="">-- Seleziona porto --</option>
                    @foreach(($freightTypeOptions ?? collect()) as $option)
                        <option value="{{ $option }}" {{ old('freight_type', $ddt->freight_type) === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="reason">Causale</label>
                <select id="reason" name="reason" class="form-control">
                    <option value="">-- Seleziona causale --</option>
                    @foreach(($reasonOptions ?? collect()) as $option)
                        <option value="{{ $option }}" {{ old('reason', $ddt->reason) === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label for="driver_signature">Firma Conducente</label>
                <input type="text" id="driver_signature" name="driver_signature" class="form-control mb-2" value="{{ old('driver_signature', $ddt->driver_signature) }}" placeholder="Nome firmatario conducente">
                <div class="border rounded bg-white ddt-signature-pad" data-signature-role="driver" style="touch-action:none;">
                    <canvas id="driver_signature_canvas" style="width:100%; height:160px; display:block;"></canvas>
                </div>
                <input type="hidden" name="driver_signature_data" id="driver_signature_data" value="{{ old('driver_signature_data') }}">
                <input type="hidden" name="driver_signature_clear" id="driver_signature_clear" value="0">
                <div class="d-flex gap-2 mt-2 align-items-center">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="driver_signature_clear_btn">Pulisci firma</button>
                    @if(!empty($ddt->driver_signature_path))
                        <img src="{{ asset('storage/' . ltrim($ddt->driver_signature_path, '/')) }}" alt="Firma conducente" id="driver_signature_preview" style="max-height:48px; border:1px solid #ddd; background:#fff;">
                    @else
                        <img src="" alt="Firma conducente" id="driver_signature_preview" style="max-height:48px; border:1px solid #ddd; background:#fff; display:none;">
                    @endif
                </div>
                <div class="form-text">Firma con dito o pennino.</div>
            </div>
            <div class="col-md-6">
                <label for="recipient_signature">Firma destinatario</label>
                <input type="text" id="recipient_signature" name="recipient_signature" class="form-control mb-2" value="{{ old('recipient_signature', $ddt->recipient_signature) }}" placeholder="Nome firmatario destinatario">
                <div class="border rounded bg-white ddt-signature-pad" data-signature-role="recipient" style="touch-action:none;">
                    <canvas id="recipient_signature_canvas" style="width:100%; height:160px; display:block;"></canvas>
                </div>
                <input type="hidden" name="recipient_signature_data" id="recipient_signature_data" value="{{ old('recipient_signature_data') }}">
                <input type="hidden" name="recipient_signature_clear" id="recipient_signature_clear" value="0">
                <div class="d-flex gap-2 mt-2 align-items-center">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="recipient_signature_clear_btn">Pulisci firma</button>
                    @if(!empty($ddt->recipient_signature_path))
                        <img src="{{ asset('storage/' . ltrim($ddt->recipient_signature_path, '/')) }}" alt="Firma destinatario" id="recipient_signature_preview" style="max-height:48px; border:1px solid #ddd; background:#fff;">
                    @else
                        <img src="" alt="Firma destinatario" id="recipient_signature_preview" style="max-height:48px; border:1px solid #ddd; background:#fff; display:none;">
                    @endif
                </div>
                <div class="form-text">Firma con dito o pennino.</div>
            </div>
        </div>

        <div class="form-group">
            <div>
                <div class="d-flex justify-content-end align-items-baseline gap-3 flex-wrap" aria-live="polite">
                    <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total', $ddt->total ?? 0), 2, ',', '.') }}</div>
                    <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.25rem;white-space:nowrap;">€ {{ number_format(old('total_with_vat', isset($ddt) ? $ddt->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) : 0), 2, ',', '.') }}</div>
                </div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" value="{{ old('total', $ddt->total ?? '') }}" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" value="{{ old('total_with_vat', isset($ddt) ? $ddt->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) : 0) }}" readonly>
        </div>

        <div class="d-flex align-items-center justify-content-between mt-4 mb-2">
            <div class="d-flex align-items-center gap-2">
                <h3 class="mb-0">Elementi DDT</h3>
                <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>
                <button type="button" class="btn btn-outline-secondary" id="newProductBtn" data-bs-toggle="modal" data-bs-target="#ddtProductModal">Nuovo Prodotto</button>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('ddts.index') }}" class="btn btn-secondary">Annulla</a>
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
                @if(isset($ddt) && $ddt->items->count())
                    @foreach($ddt->items as $i => $item)
                        <tr class="ddt-item-row-top border-bottom-0" data-item-index="{{ $i }}" style="border-top: 4px solid var(--bs-secondary) !important;">
                            <td>
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <label class="form-label mb-1">Prodotto</label>
                                        <select class="form-control ddt-product-select" name="items[{{ $i }}][product_id]" required>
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
                                <button type="button" class="btn btn-danger btn-sm" onclick="window.removeDdtItemRows && window.removeDdtItemRows(this);">Rimuovi</button>
                            </td>
                        </tr>
                        <tr class="ddt-item-row-bottom table-light border-top-0" data-item-index="{{ $i }}" style="border-bottom: 4px solid var(--bs-secondary) !important;">
                            <td colspan="2">
                                @php
                                    $productSerialOptions = optional($products->firstWhere('id', $item->product_id))->serials ?? collect();
                                    $selectedSerialIds = collect(old('items.'.$i.'.serial_ids', $item->serials->pluck('id')->all()))
                                        ->map(fn ($id) => (string) $id)
                                        ->all();
                                @endphp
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
                                    @if(config('features.third_party'))
                                    <div class="col-md-2">
                                        <label class="form-label mb-1">Lavorazione</label>
                                        <select class="form-control" name="items[{{ $i }}][processing_type_id]">
                                            <option value="">Generica</option>
                                            @foreach($processingTypes as $processingType)
                                                <option value="{{ $processingType->id }}" {{ (string) old('items.'.$i.'.processing_type_id', $item->processing_type_id) === (string) $processingType->id ? 'selected' : '' }}>
                                                    {{ $processingType->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <input type="hidden" name="items[{{ $i }}][processing_type]" value="{{ old('items.'.$i.'.processing_type', $item->processing_type) }}">
                                        <input type="hidden" name="items[{{ $i }}][third_party_price_list_id]" value="{{ old('items.'.$i.'.third_party_price_list_id', $item->third_party_price_list_id) }}">
                                        <input type="hidden" name="items[{{ $i }}][price_manually_overridden]" value="{{ old('items.'.$i.'.price_manually_overridden', $item->price_manually_overridden ? 1 : 0) }}">
                                    </div>
                                    @endif
                                    <div class="col-md-{{ config('features.third_party') ? '2' : '3' }}">
                                        <label class="form-label mb-1">Subtotale</label>
                                        <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal]" value="{{ old('items.'.$i.'.subtotal', $item->subtotal) }}" required readonly>
                                    </div>
                                    <div class="col-md-{{ config('features.third_party') ? '2' : '3' }}">
                                        <label class="form-label mb-1">Subtotale (con IVA)</label>
                                        <input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal_with_vat]" value="{{ old('items.'.$i.'.subtotal_with_vat', round(($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2)) }}" readonly>
                                    </div>
                                </div>
                                <div class="row g-2 mt-1 serial-row" data-item-index="{{ $i }}" style="display: {{ $productSerialOptions->count() ? '' : 'none' }};">
                                    <div class="col-12" data-serial-wrapper>
                                        <label class="form-label mb-1">Serial number</label>
                                        <select class="form-select ddt-serial-select" name="items[{{ $i }}][serial_ids][]" multiple size="4" data-selected-values='@json($selectedSerialIds)'>
                                            @foreach($productSerialOptions as $serial)
                                                @php
                                                    $isSelected = in_array((string) $serial->id, $selectedSerialIds, true);
                                                    $isSelectable = $serial->status === 'available' || $isSelected;
                                                @endphp
                                                <option value="{{ $serial->id }}" {{ $isSelected ? 'selected' : '' }} {{ $isSelectable ? '' : 'disabled' }}>
                                                    {{ $serial->serial_number }}@if($serial->status !== 'available') — {{ strtoupper($serial->status) }}@endif
                                                </option>
                                            @endforeach
                                        </select>
                                        <div class="form-text serial-help-text">Per articoli serializzati seleziona un seriale per ogni pezzo spedito.</div>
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
            <label class="form-label" for="notes">Note</label>
            <textarea id="notes" name="notes" class="form-control">{{ old('notes', $ddt->notes ?? '') }}</textarea>
        </div>
    </form>
</div>
    @include('quotes._product_modal', ['modalId' => 'ddtProductModal', 'modalFormId' => 'ddtProductModalForm', 'modalErrorId' => 'ddtProductModalError', 'modalSaveBtnId' => 'ddtProductModalSaveBtn', 'modalTitle' => 'Nuovo Prodotto'])
    @include('ddts._form_scripts')

@endsection
