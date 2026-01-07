@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Indirizzo</h1>
    <form action="{{ route('addresses.update', $address) }}" method="POST">
        @csrf
        @method('PUT')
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
            await loadCities(selectProvince, '{{ addslashes($address->city) }}');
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
            opt.value = c.id;
            opt.textContent = c.name;
            citySelect.appendChild(opt);
        });
        if (selectCityName) {
            // select first option matching the name
            for (const opt of citySelect.options) {
                if (opt.text === selectCityName) {
                    citySelect.value = opt.value;
                    await loadPostalCodes(opt.value);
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
    citySelect.addEventListener('change', e => loadPostalCodes(e.target.value));

    // inizializza con valori esistenti
    loadProvinces(countrySelect.value || '{{ $address->country_code ?? 'IT' }}', '{{ $address->province }}');
});
</script>
@endsection
