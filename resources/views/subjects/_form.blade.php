@php
    /** @var \App\Models\Subject|null $subject */
    $subject = $subject ?? null;
    $prefillRole = $role ?? request('role');
    $defaultIsCustomer = old('is_customer', $subject?->is_customer ?? ($prefillRole === 'customer'));
    $defaultIsSupplier = old('is_supplier', $subject?->is_supplier ?? ($prefillRole === 'supplier'));
@endphp

<div class="row g-3">
    <div class="col-12 col-md-6">
        <label class="form-label">Ragione Sociale *</label>
        <input type="text" class="form-control" name="company_name" value="{{ old('company_name', $subject?->company_name) }}" required>
    </div>
    <div class="col-12 col-md-3">
        <label class="form-label">Codice Cliente</label>
        <input type="text" class="form-control" name="customer_code" value="{{ old('customer_code', $subject?->customer_code) }}">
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
        <label class="form-label">Termini pagamento (gg)</label>
        <input type="number" min="0" max="3650" class="form-control" name="payment_terms" value="{{ old('payment_terms', $subject?->payment_terms ?? 30) }}">
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label">Fido</label>
        <input type="number" step="0.01" min="0" class="form-control" name="credit_limit" value="{{ old('credit_limit', $subject?->credit_limit ?? 0) }}">
    </div>
    <div class="col-12 col-md-4">
        <label class="form-label">Valuta</label>
        <input type="text" class="form-control" name="currency_code" value="{{ old('currency_code', $subject?->currency_code ?? 'EUR') }}">
    </div>
    <div class="col-12 col-md-4 d-flex align-items-end">
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" value="1" id="is_third_party_principal" name="is_third_party_principal" {{ old('is_third_party_principal', $subject?->is_third_party_principal) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_third_party_principal">Committente conto terzi</label>
        </div>
    </div>

    <div class="col-12">
        <label class="form-label">Indirizzo (testo libero)</label>
        <textarea class="form-control" rows="2" name="address">{{ old('address', $subject?->address) }}</textarea>
    </div>
    <div class="col-12">
        <label class="form-label">Note</label>
        <textarea class="form-control" rows="3" name="notes">{{ old('notes', $subject?->notes) }}</textarea>
    </div>
</div>

@include('partials.it_taxid_validation')
