@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Indirizzo</h1>
    <form action="{{ route('addresses.update', $address) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="form-group">
            <label for="customer_id">Cliente</label>
            @if(isset($customers))
                <select name="customer_id" id="customer_id" class="form-select" required>
                    @foreach($customers as $cust)
                        <option value="{{ $cust->id }}" {{ (string) old('customer_id', $address->customer_id) === (string) $cust->id ? 'selected' : '' }}>
                            {{ $cust->company_name }} ({{ $cust->customer_code }})
                        </option>
                    @endforeach
                </select>
            @else
                <input type="number" class="form-control" id="customer_id" name="customer_id" value="{{ old('customer_id', $address->customer_id) }}" required>
            @endif
        </div>
        <div class="form-group">
            <label for="address_type">Tipo</label>
            <select name="address_type" id="address_type" class="form-select" required>
                <option value="BILLING" {{ old('address_type', $address->address_type) === 'BILLING' ? 'selected' : '' }}>Fatturazione</option>
                <option value="SHIPPING" {{ old('address_type', $address->address_type) === 'SHIPPING' ? 'selected' : '' }}>Spedizione</option>
                <option value="LEGAL" {{ old('address_type', $address->address_type) === 'LEGAL' ? 'selected' : '' }}>Legale</option>
                <option value="OPERATIVE" {{ old('address_type', $address->address_type) === 'OPERATIVE' ? 'selected' : '' }}>Operativa</option>
            </select>
        </div>
        <div class="form-group">
            <label for="recipient_name">Destinatario (Nome/Cognome o Azienda)</label>
            <input type="text" class="form-control" id="recipient_name" name="recipient_name" value="{{ old('recipient_name', $address->recipient_name) }}" maxlength="120">
        </div>
        <div class="form-group">
            <label for="country_code">Stato</label>
            <select name="country_code" id="country_code" class="form-select">
                @foreach($countries as $country)
                    <option value="{{ $country->code }}" {{ (old('country_code', $address->country_code ?? 'IT') == $country->code) ? 'selected' : '' }}>{{ $country->name }}</option>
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
            <input type="text" class="form-control" id="zip_code" name="zip_code" value="{{ $address->zip_code }}" required>
        </div>
        <div class="form-group">
            <label for="street">Via</label>
            <input type="text" class="form-control" id="street" name="street" value="{{ $address->street }}" required>
        </div>
        <div class="form-group">
            <label for="street_number">Numero</label>
            <input type="text" class="form-control" id="street_number" name="street_number" value="{{ $address->street_number }}">
        </div>
        <button type="submit" class="btn btn-primary">Aggiorna</button>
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

    const existingCountryCode = @json(old('country_code', $address->country_code ?? 'IT'));
    const existingProvince = @json(old('province', $address->province));
    const existingCity = @json(old('city', $address->city));

    const normalize = (value) => (value ?? '').toString().trim().toLowerCase();

    async function loadProvinces(countryCode, selectProvince) {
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
        if (selectProvince) {
            provinceSelect.value = selectProvince;
            await loadCities(selectProvince, existingCity);
        }
    }

    async function loadCities(provinceCode, selectCityName) {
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
        if (selectCityName) {
            // select first option matching the name
            for (const opt of citySelect.options) {
                if (normalize(opt.text) === normalize(selectCityName) || opt.dataset.id === String(selectCityName)) {
                    citySelect.value = opt.value;
                    await loadPostalCodes(opt.dataset.id);
                    break;
                }
            }
        }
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

    // inizializza con valori esistenti
    loadProvinces(countrySelect.value || existingCountryCode, existingProvince);
});
</script>
@endsection
