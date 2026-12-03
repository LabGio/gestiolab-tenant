<details class="mt-3">
    <summary>Impostazioni FatturaPA</summary>
    <p class="text-muted mt-2">Le attività automatiche e le notifiche degli eventi saranno attivate dopo la conversione dei job.</p>
    <form method="POST" action="{{ route('platform.tenants.fatturapa.update', $tenant) }}" class="mt-2">
        @csrf
        @method('PUT')
        <div class="row g-2">
            @foreach ($fatturapaLabels as $key => $label)
                <div class="col-md-4">
                    <label class="form-label" for="fatturapa-{{ $tenant->id }}-{{ $key }}">{{ $label }}</label>
                    @if (in_array($key, \App\Models\TenantFatturapaSettings::BOOLEANS, true))
                        <select class="form-select" id="fatturapa-{{ $tenant->id }}-{{ $key }}" name="{{ $key }}">
                            <option value="1" @selected($settings->getAttribute($key))>Sì</option>
                            <option value="0" @selected(!$settings->getAttribute($key))>No</option>
                        </select>
                    @else
                        <input class="form-control" id="fatturapa-{{ $tenant->id }}-{{ $key }}"
                               name="{{ $key }}" value="{{ $settings->getAttribute($key) }}"
                               type="{{ $key === 'notification_email' ? 'email' : 'text' }}"
                               @if (!in_array($key, ['notification_email', 'xml_sistema_emittente'], true)) required @endif>
                    @endif
                </div>
            @endforeach
        </div>
        <button class="btn btn-outline-primary btn-sm mt-2" type="submit">Salva impostazioni</button>
    </form>
    <p class="mt-3 mb-1">Chiave API: {{ $settings->getRawOriginal('api_key') ? 'configurata' : 'non configurata' }}</p>
    <form method="POST" action="{{ route('platform.tenants.fatturapa.key.update', $tenant) }}" autocomplete="off">
        @csrf
        @method('PUT')
        <label for="fatturapa-key-{{ $tenant->id }}" class="form-label">Nuova chiave API</label>
        <input id="fatturapa-key-{{ $tenant->id }}" name="api_key" type="password" maxlength="512" class="form-control" autocomplete="new-password" required>
        <div class="form-check mt-2">
            <input id="fatturapa-verified-{{ $tenant->id }}" name="verified" value="1" type="checkbox" class="form-check-input" required>
            <label for="fatturapa-verified-{{ $tenant->id }}" class="form-check-label">Ho verificato che la chiave appartiene a questa azienda.</label>
        </div>
        <button class="btn btn-outline-primary btn-sm mt-2" type="submit">Salva o sostituisci chiave</button>
    </form>
    @if ($settings->getRawOriginal('api_key'))
        <form method="POST" action="{{ route('platform.tenants.fatturapa.key.destroy', $tenant) }}" class="mt-2">
            @csrf
            @method('DELETE')
            <button class="btn btn-outline-danger btn-sm" type="submit">Rimuovi chiave</button>
        </form>
    @endif
</details>
