@php
    /** @var \App\Models\Subject|null $subject */
    $subject = $subject ?? null;
    $prefillRole = $role ?? request('role');
    $defaultIsCustomer = old('is_customer', $subject?->is_customer ?? ($prefillRole === 'customer'));
    $defaultIsSupplier = old('is_supplier', $subject?->is_supplier ?? ($prefillRole === 'supplier'));
    $isEdit = (bool) ($subject?->id ?? false);
    $cancelUrl = $isEdit ? route('subjects.show', $subject) : route('subjects.index');
    $saveLabel = $isEdit ? 'Salva modifiche' : 'Salva';
    $extraOpen =
        filled(old('dichiarazione_intento_protocollo', $subject?->dichiarazione_intento_protocollo)) ||
        filled(old('dichiarazione_intento_data', optional($subject?->dichiarazione_intento_data)->format('Y-m-d'))) ||
        filled(old('pec', $subject?->pec)) ||
        filled(old('sdi_code', $subject?->sdi_code)) ||
        (float) old('credit_limit', $subject?->credit_limit ?? 0) > 0 ||
        strtoupper((string) old('currency_code', $subject?->currency_code ?? 'EUR')) !== 'EUR' ||
        filled(old('payment_method_id', $subject?->payment_method_id));
@endphp

<div class="row g-3">
    <div class="col-12 col-md-9">
        <label class="form-label">Ragione Sociale *</label>
        <input type="text" class="form-control" name="company_name" value="{{ old('company_name', $subject?->company_name) }}" required>
    </div>
    <div class="col-12 col-md-3 d-flex align-items-end gap-3">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" value="1" id="is_customer" name="is_customer" {{ $defaultIsCustomer ? 'checked' : '' }}>
            <label class="form-check-label" for="is_customer">Cliente</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" value="1" id="is_supplier" name="is_supplier" {{ $defaultIsSupplier ? 'checked' : '' }}>
            <label class="form-check-label" for="is_supplier">Fornitore</label>
        </div>
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Partita IVA</label>
        <input type="text" id="vat_number" class="form-control" name="vat_number" value="{{ old('vat_number', $subject?->vat_number) }}">
        <div class="invalid-feedback"></div>
    </div>
    <div class="col-12 col-md-3">
        <label class="form-label">Codice Fiscale</label>
        <input type="text" id="tax_code" class="form-control" name="tax_code" value="{{ old('tax_code', $subject?->tax_code) }}">
        <div class="invalid-feedback"></div>
    </div>
    <div class="col-12 col-md-3">
        <label class="form-label">Stato *</label>
        @php $status = old('status', $subject?->status ?? 'ACTIVE'); @endphp
        <select class="form-select" name="status" required>
            <option value="ACTIVE" {{ $status === 'ACTIVE' ? 'selected' : '' }}>ATTIVO</option>
            <option value="INACTIVE" {{ $status === 'INACTIVE' ? 'selected' : '' }}>INATTIVO</option>
            <option value="SUSPENDED" {{ $status === 'SUSPENDED' ? 'selected' : '' }}>SOSPESO</option>
        </select>
    </div>
    <div class="col-12 col-md-3">
        <label class="form-label">Tipo Cliente</label>
        @php $ctype = old('customer_type', $subject?->customer_type ?? 'COMPANY'); @endphp
        <select class="form-select" name="customer_type">
            <option value="COMPANY" {{ $ctype === 'COMPANY' ? 'selected' : '' }}>Azienda</option>
            <option value="FREELANCE" {{ $ctype === 'FREELANCE' ? 'selected' : '' }}>Libero Professionista</option>
            <option value="PRIVATE" {{ $ctype === 'PRIVATE' ? 'selected' : '' }}>Privato</option>
        </select>
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label">Email</label>
        <input type="email" class="form-control" name="email" value="{{ old('email', $subject?->email) }}">
    </div>
    <div class="col-12 col-md-4">
        <label class="form-label">Telefono</label>
        <input type="text" class="form-control" name="phone" value="{{ old('phone', $subject?->phone) }}">
    </div>
    <div class="col-12 col-md-4">
        <label class="form-label d-block">&nbsp;</label>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <button class="btn btn-primary" type="submit">{{ $saveLabel }}</button>
            <a href="{{ $cancelUrl }}" class="btn btn-outline-secondary">Annulla</a>
            <button
                class="btn btn-outline-warning"
                type="button"
                id="subjectsExtraToggle"
                data-bs-toggle="collapse"
                data-bs-target="#subjectsExtraFields"
                aria-expanded="{{ $extraOpen ? 'true' : 'false' }}"
                aria-controls="subjectsExtraFields"
            >
                {{ $extraOpen ? 'Nascondi altri dati' : 'Mostra altri dati' }}
            </button>
        </div>
    </div>

    <div class="col-12">
        <label class="form-label">Note</label>
        <textarea class="form-control" rows="3" name="notes">{{ old('notes', $subject?->notes) }}</textarea>
    </div>

    <div class="col-12 collapse {{ $extraOpen ? 'show' : '' }}" id="subjectsExtraFields">
        <div class="row g-3">
            <div class="col-12 col-md-4">
                <label class="form-label">PEC</label>
                <input type="email" class="form-control" name="pec" value="{{ old('pec', $subject?->pec) }}" placeholder="cliente@pec.it">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Codice destinatario</label>
                <input type="text" class="form-control text-uppercase" name="sdi_code" value="{{ old('sdi_code', $subject?->sdi_code) }}" maxlength="7" placeholder="0000000">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Modalità pagamento</label>
                <select class="form-select" name="payment_method_id">
                    <option value="">-- Nessuna modalità selezionata --</option>
                    @foreach(($paymentMethods ?? collect()) as $paymentMethod)
                        <option value="{{ $paymentMethod->id }}" {{ (string) old('payment_method_id', $subject?->payment_method_id) === (string) $paymentMethod->id ? 'selected' : '' }}>{{ $paymentMethod->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Fido</label>
                <input type="number" step="0.01" min="0" class="form-control" name="credit_limit" value="{{ old('credit_limit', $subject?->credit_limit ?? 0) }}">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Valuta</label>
                <input type="text" class="form-control" name="currency_code" value="{{ old('currency_code', $subject?->currency_code ?? 'EUR') }}">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Protocollo dichiarazione d'intento</label>
                <input type="text" class="form-control" name="dichiarazione_intento_protocollo" value="{{ old('dichiarazione_intento_protocollo', $subject?->dichiarazione_intento_protocollo) }}">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Data dichiarazione d'intento</label>
                <input type="text" class="form-control" id="dichiarazione_intento_data" name="dichiarazione_intento_data" value="{{ old('dichiarazione_intento_data', optional($subject?->dichiarazione_intento_data)->format('Y-m-d')) }}">
            </div>
        </div>
    </div>
    @if(app(\App\Services\TenantFeatures::class)->enabled('third_party'))
        <div class="col-12 col-md-4 d-flex align-items-end">
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" value="1" id="is_third_party_principal" name="is_third_party_principal" {{ old('is_third_party_principal', $subject?->is_third_party_principal) ? 'checked' : '' }}>
                <label class="form-check-label" for="is_third_party_principal">Committente conto terzi</label>
            </div>
        </div>
    @endif

</div>

@include('partials.it_taxid_validation')
