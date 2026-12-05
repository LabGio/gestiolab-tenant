<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $tenant->name }} - Amministrazione piattaforma</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
@include('partials.local-browser-test-banner')
<main class="container py-4">
    <a href="{{ route('platform.index') }}">Torna alle aziende</a>
    <h1 class="h3 mt-3">{{ $tenant->name }}</h1>

    @foreach (['success', 'warning'] as $message)
        @if (session($message))
            <div class="alert alert-{{ $message }}" role="status">{{ session($message) }}</div>
        @endif
    @endforeach
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <section class="border rounded p-3 mb-3">
        <h2 class="h5">Stato azienda</h2>
        <p>Stato: <strong>{{ $tenant->status === 'active' ? 'Attiva' : 'Sospesa' }}</strong></p>
        <p>La sospensione non interrompe le attività già avviate. Se un invio di promemoria è in corso, riprovare al termine.</p>
        <form method="POST" action="{{ route('platform.tenants.status.update', $tenant) }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="status" value="{{ $tenant->status === 'active' ? 'suspended' : 'active' }}">
            <button class="btn btn-outline-warning" type="submit">{{ $tenant->status === 'active' ? 'Sospendi azienda' : 'Riattiva azienda' }}</button>
        </form>
    </section>

    <section class="border rounded p-3 mb-3">
        <h2 class="h5">Moduli</h2>
        @if (!$tenant->featureSettings)
            <p class="text-danger">Moduli non configurati</p>
        @endif
        <form method="POST" action="{{ route('platform.tenants.features.update', $tenant) }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="features_present" value="1">
            <fieldset>
                <legend class="fs-6">Moduli abilitati</legend>
                @foreach ($features as $key => $label)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="features[]" value="{{ $key }}" id="feature-{{ $tenant->id }}-{{ $key }}" @checked($tenant->featureSettings?->getAttribute($key))>
                        <label class="form-check-label" for="feature-{{ $tenant->id }}-{{ $key }}">{{ $label }}</label>
                    </div>
                @endforeach
            </fieldset>
            <button class="btn btn-outline-primary mt-2" type="submit">Salva moduli</button>
        </form>
    </section>

    <section class="border rounded p-3 mb-3">
        <h2 class="h5">Impostazioni assistenza</h2>
        @if ($tenant->assistanceSettings)
            <form method="POST" action="{{ route('platform.tenants.assistance.update', $tenant) }}">
                @csrf
                @method('PUT')
                @include('company._assistance_fields', ['labels' => $assistanceLabels, 'settings' => $tenant->assistanceSettings, 'fieldPrefix' => 'assistance-'.$tenant->id, 'useOldInput' => false])
                <button class="btn btn-outline-primary mt-2" type="submit">Salva assistenza</button>
            </form>
        @else
            <p class="text-danger">Impostazioni assistenza non configurate</p>
        @endif
    </section>

    <section class="border rounded p-3 mb-3">
        @if ($tenant->fatturapaSettings)
            @include('platform._fatturapa_settings', ['settings' => $tenant->fatturapaSettings])
        @else
            <h2 class="h5">Impostazioni FatturaPA</h2>
            <p class="text-danger">Impostazioni FatturaPA non configurate</p>
        @endif
    </section>
</main>
</body>
</html>
