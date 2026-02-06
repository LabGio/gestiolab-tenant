<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body>
    <p>Gentile {{ $cs->customer?->company_name ?? 'Cliente' }},</p>

    <p>il tuo abbonamento <strong>{{ $cs->subscription?->name ?? 'Assistenza' }}</strong> è in scadenza.</p>

    <ul>
        <li>Scadenza: <strong>{{ optional($cs->end_date)->format('d/m/Y') }}</strong></li>
        <li>Minuti residui: <strong>{{ (int)($cs->remaining_minutes ?? 0) }} min</strong></li>
    </ul>

    <p>Ti consigliamo di contattarci per il rinnovo (entro {{ (int) $daysThreshold }} giorni dalla scadenza).</p>

    <p>Cordiali saluti,</p>
    <p>{{ config('app.name') }}</p>
</body>
</html>
