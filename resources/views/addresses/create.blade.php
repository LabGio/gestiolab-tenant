@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Aggiungi Indirizzo</h1>
    <form action="{{ route('addresses.store') }}" method="POST">
        @csrf
        <div class="form-group">
            <label for="subject_id">Anagrafica</label>
            <input type="hidden" id="subject_id" name="subject_id" value="{{ old('subject_id', $subject->id) }}">
            <div class="form-control d-flex justify-content-between align-items-center" style="min-height: 42px;">
                <div>
                    <strong>{{ $subject->company_name }}</strong>
                    @if($subject->customer_code)
                        <span class="text-muted">({{ $subject->customer_code }})</span>
                    @endif
                </div>
                <div class="d-flex align-items-center gap-2">
                    @if($subject->is_customer)
                        <span class="badge bg-primary">Cliente</span>
                    @endif
                    @if($subject->is_supplier)
                        <span class="badge bg-warning text-dark">Fornitore</span>
                    @endif
                    <a href="{{ route('subjects.show', $subject) }}" class="btn btn-sm btn-outline-secondary">Apri anagrafica</a>
                </div>
            </div>
        </div>
        <div class="form-group">
            <label>Tipi (selezione multipla)</label>
            @php
                $selectedTypes = collect(old('address_types', ['BILLING']))->map(fn ($v) => strtoupper((string) $v))->all();
            @endphp
            <div class="d-flex flex-wrap gap-3">
                @foreach($addressTypes as $typeCode => $typeLabel)
                    <div class="form-check">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            name="address_types[]"
                            id="address_type_{{ strtolower($typeCode) }}"
                            value="{{ $typeCode }}"
                            {{ in_array($typeCode, $selectedTypes, true) ? 'checked' : '' }}
                        >
                        <label class="form-check-label" for="address_type_{{ strtolower($typeCode) }}">{{ $typeLabel }}</label>
                    </div>
                @endforeach
            </div>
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
        <a href="{{ route('subjects.show', $subject) }}" class="btn btn-secondary">Annulla</a>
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
    const provincesUrlTemplate = @json(route('locations.provinces', ['countryCode' => '__COUNTRY__']));
    const citiesUrlTemplate = @json(route('locations.cities', ['provinceCode' => '__PROVINCE__']));
    const postalCodesUrlTemplate = @json(route('locations.postalCodes', ['cityId' => '__CITY__']));

    let provincesController = null;
    let citiesController = null;
    let postalCodesController = null;
    let provincesRequestId = 0;
    let citiesRequestId = 0;
    let postalCodesRequestId = 0;

    async function loadProvinces(countryCode) {
        const requestId = ++provincesRequestId;
        if (provincesController) {
            provincesController.abort();
        }
        provincesController = new AbortController();

        provinceSelect.innerHTML = '<option value="">-- Seleziona Provincia --</option>';
        citySelect.innerHTML = '<option value="">-- Seleziona Comune --</option>';
        zipInput.value = '';
        if (!countryCode) return;
        try {
            const url = provincesUrlTemplate.replace('__COUNTRY__', encodeURIComponent(countryCode));
            const res = await fetch(url, {
                signal: provincesController.signal,
            });
            if (!res.ok || requestId !== provincesRequestId) return;
            const provinces = await res.json();
            if (requestId !== provincesRequestId) return;

            provinces.forEach(p => {
                const opt = document.createElement('option');
                opt.value = p.code;
                opt.textContent = `${p.name} (${p.code})`;
                provinceSelect.appendChild(opt);
            });
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.error('Errore caricamento province:', error);
            }
        }
    }

    async function loadCities(provinceCode) {
        const requestId = ++citiesRequestId;
        if (citiesController) {
            citiesController.abort();
        }
        citiesController = new AbortController();

        citySelect.innerHTML = '<option value="">-- Seleziona Comune --</option>';
        zipInput.value = '';
        if (!provinceCode) return;
        try {
            const url = citiesUrlTemplate.replace('__PROVINCE__', encodeURIComponent(provinceCode));
            const res = await fetch(url, {
                signal: citiesController.signal,
            });
            if (!res.ok || requestId !== citiesRequestId) return;
            const cities = await res.json();
            if (requestId !== citiesRequestId) return;

            cities.forEach(c => {
                const opt = document.createElement('option');
                // Salviamo nel DB il nome del comune (value), ma teniamo l'ID per il lookup dei CAP.
                opt.value = c.name;
                opt.dataset.id = c.id;
                opt.textContent = c.name;
                citySelect.appendChild(opt);
            });
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.error('Errore caricamento comuni:', error);
            }
        }
    }

    async function loadPostalCodes(cityId) {
        const requestId = ++postalCodesRequestId;
        if (postalCodesController) {
            postalCodesController.abort();
        }
        postalCodesController = new AbortController();

        zipInput.value = '';
        if (!cityId) return;
        try {
            const url = postalCodesUrlTemplate.replace('__CITY__', encodeURIComponent(cityId));
            const res = await fetch(url, {
                signal: postalCodesController.signal,
            });
            if (!res.ok || requestId !== postalCodesRequestId) return;
            const codes = await res.json();
            if (requestId !== postalCodesRequestId) return;

            if (codes.length) {
                zipInput.value = codes[0].code;
            } else {
                zipInput.value = '';
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.error('Errore caricamento CAP:', error);
            }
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
