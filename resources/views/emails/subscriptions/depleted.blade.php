<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body>
    <p>Gentile {{ $cs->customer?->company_name ?? 'Cliente' }},</p>

    <p>ti informiamo che il tuo abbonamento <strong>{{ $cs->subscription?->name ?? 'Assistenza' }}</strong> risulta <strong>esaurito</strong>.</p>

    <ul>
        <li>Minuti residui: <strong>{{ (int)($cs->remaining_minutes ?? 0) }} min</strong></li>
        <li>Scadenza: <strong>{{ optional($cs->end_date)->format('d/m/Y') }}</strong></li>
    </ul>

    <p>Per continuare a usufruire dell’assistenza, puoi rinnovare l’abbonamento o richiedere un intervento a consumo.</p>

    <p>Cordiali saluti,</p>
    <p>{{ config('app.name') }}</p>
</body>
</html>
