@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Aggiungi Indirizzo</h1>
    <form action="{{ route('addresses.store') }}" method="POST">
        @csrf
        <div class="form-group">
            <label for="customer_id">Cliente</label>
            @if(isset($customers))
                <select name="customer_id" id="customer_id" class="form-select" required>
                    @foreach($customers as $cust)
                        <option value="{{ $cust->id }}" {{ request('customer_id') == $cust->id ? 'selected' : '' }}>{{ $cust->company_name }} ({{ $cust->customer_code }})</option>
                    @endforeach
                </select>
            @else
                <input type="number" class="form-control" id="customer_id" name="customer_id" value="{{ request('customer_id') }}" required>
            @endif
        </div>
        <div class="form-group">
            <label for="address_type">Tipo</label>
            <select name="address_type" id="address_type" class="form-select">
                <option value="BILLING">Fatturazione</option>
                <option value="SHIPPING">Spedizione</option>
                <option value="LEGAL">Legale</option>
                <option value="OPERATIVE">Operativa</option>
            </select>
        </div>
        <div class="form-group">
            <label for="recipient_name">Destinatario (Nome/Cognome o Azienda)</label>
            <input type="text" class="form-control" id="recipient_name" name="recipient_name" value="{{ old('recipient_name', request('recipient_name')) }}" maxlength="120">
        </div>
        <div class="form-group">
            <label for="country_code">Stato</label>
            <select name="country_code" id="country_code" class="form-select">
                @foreach($countries as $country)
                    <option value="{{ $country->code }}" {{ (old('country_code', request('country_code', 'IT')) == $country->code) ? 'selected' : '' }}>{{ $country->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label for="province">Provincia</label>
            <select name="province" id="province" class="form-select" required>
                <option value="">-- Seleziona Provincia --</option>
            </select>
        </div>
        <div class="form-group">
            <label for="city">Città</label>
            <select name="city" id="city" class="form-select" required>
                <option value="">-- Seleziona Comune --</option>
            </select>
        </div>
        <div class="form-group">
            <label for="zip_code">CAP</label>
            <input type="text" class="form-control" id="zip_code" name="zip_code" value="{{ old('zip_code', request('zip_code')) }}" required>
        </div>
        <div class="form-group">
            <label for="street">Via</label>
            <input type="text" class="form-control" id="street" name="street" required>
        </div>
        <div class="form-group">
            <label for="street_number">Numero</label>
            <input type="text" class="form-control" id="street_number" name="street_number">
        </div>
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="{{ route('addresses.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function(){
    const countrySelect = document.getElementById('country_code');
    const provinceSelect = document.getElementById('province');
    const citySelect = document.getElementById('city');
    const zipInput = document.getElementById('zip_code');

    async function loadProvinces(countryCode) {
        provinceSelect.innerHTML = '<option value="">-- Seleziona Provincia --</option>';
        citySelect.innerHTML = '<option value="">-- Seleziona Comune --</option>';
        zipInput.value = '';
        if (!countryCode) return;
        const res = await fetch(`/locations/provinces/${countryCode}`);
        if (!res.ok) return;
        const provinces = await res.json();
        provinces.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.code;
            opt.textContent = `${p.name} (${p.code})`;
            provinceSelect.appendChild(opt);
        });
    }

    async function loadCities(provinceCode) {
        citySelect.innerHTML = '<option value="">-- Seleziona Comune --</option>';
        zipInput.value = '';
        if (!provinceCode) return;
        const res = await fetch(`/locations/cities/${provinceCode}`);
        if (!res.ok) return;
        const cities = await res.json();
        cities.forEach(c => {
            const opt = document.createElement('option');
            // Salviamo nel DB il nome del comune (value), ma teniamo l'ID per il lookup dei CAP.
            opt.value = c.name;
            opt.dataset.id = c.id;
            opt.textContent = c.name;
            citySelect.appendChild(opt);
        });
    }

    async function loadPostalCodes(cityId) {
        zipInput.value = '';
        if (!cityId) return;
        const res = await fetch(`/locations/postal-codes/${cityId}`);
        if (!res.ok) return;
        const codes = await res.json();
        if (codes.length) {
            zipInput.value = codes[0].code;
        } else {
            zipInput.value = '';
        }
    }

    countrySelect.addEventListener('change', e => loadProvinces(e.target.value));
    provinceSelect.addEventListener('change', e => loadCities(e.target.value));
    citySelect.addEventListener('change', () => {
        const selected = citySelect.options[citySelect.selectedIndex];
        loadPostalCodes(selected?.dataset?.id || '');
    });

    // inizializza con valore selezionato
    loadProvinces(countrySelect.value || 'IT');
});
</script>
@endsection
