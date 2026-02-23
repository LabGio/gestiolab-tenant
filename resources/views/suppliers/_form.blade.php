@php
    /** @var \App\Models\Supplier|null $supplier */
@endphp

<div class="row g-3">
    <div class="col-12">
        <label class="form-label">Ragione Sociale *</label>
        <input type="text" name="company_name" class="form-control" value="{{ old('company_name', $supplier?->company_name) }}" required>
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label">Partita IVA</label>
        <input type="text" id="vat_number" name="vat_number" class="form-control" value="{{ old('vat_number', $supplier?->vat_number) }}">
        <div class="invalid-feedback"></div>
    </div>
    <div class="col-12 col-md-4">
        <label class="form-label">Codice Fiscale</label>
        <input type="text" id="tax_code" name="tax_code" class="form-control" value="{{ old('tax_code', $supplier?->tax_code) }}">
        <div class="invalid-feedback"></div>
    </div>
    <div class="col-12 col-md-4">
        <label class="form-label">Termini pagamento (giorni)</label>
        <input type="number" name="payment_terms" class="form-control" value="{{ old('payment_terms', $supplier?->payment_terms ?? 30) }}" min="0" max="3650">
    </div>

    <div class="col-12">
        <label class="form-label">Indirizzo</label>
        <textarea name="address" class="form-control" rows="2">{{ old('address', $supplier?->address) }}</textarea>
    </div>

    <div class="col-12 col-md-6">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" value="{{ old('email', $supplier?->email) }}">
    </div>
    <div class="col-12 col-md-6">
        <label class="form-label">Telefono</label>
        <input type="text" name="phone" class="form-control" value="{{ old('phone', $supplier?->phone) }}">
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label">Stato *</label>
        <select name="status" class="form-select" required>
            @php $status = old('status', $supplier?->status ?? 'ACTIVE'); @endphp
            <option value="ACTIVE" {{ $status === 'ACTIVE' ? 'selected' : '' }}>ATTIVO</option>
            <option value="INACTIVE" {{ $status === 'INACTIVE' ? 'selected' : '' }}>INATTIVO</option>
        </select>
    </div>

    <div class="col-12">
        <label class="form-label">Note</label>
        <textarea name="notes" class="form-control" rows="3">{{ old('notes', $supplier?->notes) }}</textarea>
    </div>
</div>

@include('partials.it_taxid_validation')
