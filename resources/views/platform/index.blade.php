<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Amministrazione piattaforma</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<main class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3">Amministrazione piattaforma</h1>
        <form method="POST" action="{{ route('platform.logout') }}">
            @csrf
            <button type="submit" class="btn btn-outline-secondary">Esci</button>
        </form>
    </div>

    @foreach (['success', 'warning'] as $message)
        @if (session($message))
            <div class="alert alert-{{ $message }}">{{ session($message) }}</div>
        @endif
    @endforeach
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($missedReminders->isNotEmpty())
        <section class="mb-4">
            <h2 class="h5">Promemoria già scaduti alla riattivazione</h2>
            <p>Questi promemoria non saranno inviati automaticamente. La presa in carico non ne autorizza l'invio.</p>
            @foreach ($missedReminders as $reminder)
                <div class="border rounded p-2 mb-2">
                    <div>{{ $reminder->tenant_name }} — impegno #{{ $reminder->agenda_item_id }} — promemoria #{{ $reminder->reminder_id }}</div>
                    <div>Scadenza: {{ $reminder->due_at }}</div>
                    <form method="POST" action="{{ route('platform.reminders.acknowledge', $reminder->id) }}">
                        @csrf
                        <button class="btn btn-outline-primary btn-sm">Preso in carico</button>
                    </form>
                </div>
            @endforeach
        </section>
    @endif

    @if ($orphanedAutomations->isNotEmpty())
        <section class="mb-4">
            <h2 class="h5">Automazioni da verificare</h2>
            <p>Il lavoro non è stato trovato in coda. Verifica gli effetti precedenti prima di decidere: il nuovo tentativo può ripeterli.</p>
            @foreach ($orphanedAutomations as $schedule)
                <div class="border rounded p-2 mb-2">
                    <div>{{ $schedule->tenant_name }} — {{ $schedule->automation }}</div>
                    <div>Turno: {{ $schedule->last_slot }} — aggiornato: {{ $schedule->updated_at }}</div>
                    <form method="POST" action="{{ route('platform.automation.resolve', $schedule->id) }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $schedule->pending_token }}">
                        <button class="btn btn-outline-primary btn-sm" name="resolution" value="completed">Già completato</button>
                        <button class="btn btn-outline-warning btn-sm" name="resolution" value="retry">Autorizza nuovo tentativo</button>
                    </form>
                </div>
            @endforeach
        </section>
    @endif

    @if ($uncertainMail->isNotEmpty())
        <section class="mb-4">
            <h2 class="h5">Invii email da verificare</h2>
            <p>Prima di decidere, verificare che non vi sia un invio ancora in corso e controllare la consegna precedente.</p>
            @foreach ($uncertainMail as $delivery)
                <div class="border rounded p-2 mb-2">
                    <div>{{ $delivery->tenant->name }} — {{ $delivery->kind }} #{{ $delivery->subject_id }}</div>
                    <div>{{ $delivery->recipient }} — {{ $delivery->created_at }}</div>
                    @if ($delivery->pending_recipient)
                        <div>Nuovo destinatario: {{ $delivery->pending_recipient }}</div>
                    @endif
                    <form method="POST" action="{{ route('platform.mail.resolve', $delivery) }}">
                        @csrf
                        <button class="btn btn-outline-primary btn-sm" name="resolution" value="sent">Già inviata</button>
                        <button class="btn btn-outline-warning btn-sm" name="resolution" value="retry_authorized">Autorizza nuovo invio</button>
                    </form>
                </div>
            @endforeach
        </section>
    @endif

    <h2 class="h5">Crea azienda e primo amministratore</h2>
    <form method="POST" action="{{ route('platform.tenants.store') }}" class="row g-3 mb-4">
        @csrf
        <div class="col-md-4">
            <label for="tenant_name" class="form-label">Azienda</label>
            <input id="tenant_name" name="tenant_name" value="{{ old('tenant_name') }}" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label for="admin_name" class="form-label">Nome amministratore</label>
            <input id="admin_name" name="admin_name" value="{{ old('admin_name') }}" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label for="admin_email" class="form-label">Email amministratore</label>
            <input id="admin_email" name="admin_email" type="email" value="{{ old('admin_email') }}" class="form-control" required>
        </div>
        <fieldset class="col-12">
            <legend class="fs-6">Moduli abilitati</legend>
            <input type="hidden" name="features_present" value="1">
            @foreach ($features as $key => $label)
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="features[]" value="{{ $key }}" id="new-feature-{{ $key }}" @checked(in_array($key, old('features', []), true))>
                    <label class="form-check-label" for="new-feature-{{ $key }}">{{ $label }}</label>
                </div>
            @endforeach
        </fieldset>
        <fieldset class="col-12">
            <legend class="fs-6">Numeri iniziali per l'anno {{ now()->year }}</legend>
            <div class="row g-2">
                @foreach ($numberingStarts as $key => $label)
                    <div class="col-md-4">
                        <label for="numbering-{{ $key }}" class="form-label">{{ $label }}</label>
                        <input id="numbering-{{ $key }}" name="numbering[{{ $key }}]" type="number" min="1" max="4294967295" value="{{ old('numbering.'.$key, 1) }}" class="form-control" required>
                    </div>
                @endforeach
            </div>
        </fieldset>
        <div class="col-12"><button class="btn btn-primary" type="submit">Crea azienda</button></div>
    </form>

    <h2 class="h5">Aziende</h2>
    <p>La sospensione non interrompe le attività già avviate. Se un invio di promemoria è in corso, riprovare al termine.</p>
    <ul class="list-group">
        @forelse ($tenants as $tenant)
            <li class="list-group-item">
                <strong>{{ $tenant->name }}</strong> — {{ $tenant->status === 'active' ? 'Attiva' : 'Sospesa' }}
                <form method="POST" action="{{ route('platform.tenants.status.update', $tenant) }}" class="mt-2">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="status" value="{{ $tenant->status === 'active' ? 'suspended' : 'active' }}">
                    <button class="btn btn-outline-warning btn-sm" type="submit">{{ $tenant->status === 'active' ? 'Sospendi azienda' : 'Riattiva azienda' }}</button>
                </form>
                @if (!$tenant->featureSettings)
                    <span class="text-danger">Moduli non configurati</span>
                @endif
                <form method="POST" action="{{ route('platform.tenants.features.update', $tenant) }}" class="mt-2">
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
                    <button class="btn btn-outline-primary btn-sm mt-2" type="submit">Salva moduli</button>
                </form>
                @if ($tenant->assistanceSettings)
                    <form method="POST" action="{{ route('platform.tenants.assistance.update', $tenant) }}" class="mt-3">
                        @csrf
                        @method('PUT')
                        <fieldset>
                            <legend class="fs-6">Impostazioni assistenza</legend>
                            @include('company._assistance_fields', ['labels' => $assistanceLabels, 'settings' => $tenant->assistanceSettings, 'fieldPrefix' => 'assistance-'.$tenant->id, 'useOldInput' => false])
                        </fieldset>
                        <button class="btn btn-outline-primary btn-sm mt-2" type="submit">Salva assistenza</button>
                    </form>
                @else
                    <span class="text-danger">Impostazioni assistenza non configurate</span>
                @endif
                @if ($tenant->fatturapaSettings)
                    @include('platform._fatturapa_settings', ['settings' => $tenant->fatturapaSettings])
                @else
                    <span class="text-danger">Impostazioni FatturaPA non configurate</span>
                @endif
            </li>
        @empty
            <li class="list-group-item">Nessuna azienda presente.</li>
        @endforelse
    </ul>
    <a class="btn btn-outline-secondary mt-3" href="{{ route('platform.audit') }}">Registro audit</a>
</main>
</body>
</html>
