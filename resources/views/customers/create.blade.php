@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Aggiungi Anagrafica</h1>
    <form action="{{ route('customers.store') }}" method="POST">
        @csrf
        <div class="form-group">
            <label for="customer_code">Codice Anagrafica</label>
            <input type="text" class="form-control" id="customer_code" name="customer_code" required>
        </div>
        <div class="form-group">
            <label for="company_name">Ragione Sociale</label>
            <input type="text" class="form-control" id="company_name" name="company_name" required>
        </div>
        <div class="form-group">
            <label for="vat_number">Partita IVA</label>
            <input type="text" class="form-control" id="vat_number" name="vat_number">
            <div class="invalid-feedback"></div>
        </div>
        <div class="form-group">
            <label for="tax_code">Codice Fiscale</label>
            <input type="text" class="form-control" id="tax_code" name="tax_code">
            <div class="invalid-feedback"></div>
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email" required>
        </div>
        <div class="form-group">
            <label for="phone">Telefono</label>
            <input type="text" class="form-control" id="phone" name="phone">
        </div>
        <div class="form-group">
            <label for="customer_type">Tipo Anagrafica</label>
            <select name="customer_type" id="customer_type" class="form-select">
                <option value="COMPANY">Azienda</option>
                <option value="FREELANCE">Libero Professionista</option>
                <option value="PRIVATE">Privato</option>
            </select>
        </div>
        <div class="form-group">
            <label for="status">Stato</label>
            <select name="status" id="status" class="form-select">
                <option value="ACTIVE">Attivo</option>
                <option value="INACTIVE">Inattivo</option>
                <option value="SUSPENDED">Sospeso</option>
            </select>
        </div>
        <div class="form-check mb-3 mt-2">
            <input class="form-check-input" type="checkbox" value="1" id="is_third_party_principal" name="is_third_party_principal" {{ old('is_third_party_principal') ? 'checked' : '' }}>
            <label class="form-check-label" for="is_third_party_principal">
                Anagrafica abilitata come committente conto terzi
            </label>
        </div>
        <div class="form-group">
            <label for="payment_terms">Termini di pagamento (giorni)</label>
            <input type="number" class="form-control" id="payment_terms" name="payment_terms" value="30">
        </div>
        <div class="form-group">
            <label for="credit_limit">Fido</label>
            <input type="number" step="0.01" class="form-control" id="credit_limit" name="credit_limit" value="0.00">
        </div>
        <div class="form-group">
            <label for="currency_code">Valuta</label>
            <input type="text" class="form-control" id="currency_code" name="currency_code" value="EUR">
        </div>
        <div class="form-group">
            <label for="notes">Note</label>
            <textarea class="form-control" id="notes" name="notes"></textarea>
        </div>
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="{{ route('customers.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>

@include('partials.it_taxid_validation')
@endsection
