<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body>
    <p>Gentile {{ $cs->customer?->company_name ?? 'Cliente' }},</p>

    <p>il tuo abbonamento <strong>{{ $cs->subscription?->name ?? 'Assistenza' }}</strong> sta per esaurirsi.</p>

    <ul>
        <li>Minuti residui: <strong>{{ (int)($cs->remaining_minutes ?? 0) }} min</strong></li>
        <li>Scadenza: <strong>{{ optional($cs->end_date)->format('d/m/Y') }}</strong></li>
    </ul>

    <p>Se vuoi evitare interruzioni, ti consigliamo di pianificare il rinnovo.</p>

    <p>Cordiali saluti,</p>
    <p>{{ config('app.name') }}</p>
</body>
</html>
