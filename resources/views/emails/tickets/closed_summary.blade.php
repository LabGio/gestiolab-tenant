<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body>
    <p>Gentile {{ $ticket->customer?->company_name ?? 'Cliente' }},</p>

    <p>il ticket <strong>#{{ $ticket->id }}</strong> ({{ $ticket->title }}) è stato chiuso.</p>

    <h3>Riepilogo attività</h3>
    <ul>
        <li>Tempo lavorato: <strong>{{ (int)($summary['total_minutes'] ?? 0) }} min</strong></li>
        <li>Minuti inclusi: <strong>{{ (int)($summary['included_minutes'] ?? 0) }} min</strong></li>
        <li>Minuti extra (fatturabili/immediati): <strong>{{ (int)($summary['extra_minutes'] ?? 0) }} min</strong></li>
        <li>Minuti differiti (scalati al prossimo abbonamento): <strong>{{ (int)($summary['deferred_minutes'] ?? 0) }} min</strong></li>
    </ul>

    @if(!empty($summary['has_subscription']))
        <p>Residuo abbonamento: <strong>{{ (int)($summary['remaining_minutes'] ?? 0) }} min</strong></p>
    @else
        <h3>Ticket senza abbonamento</h3>
        <p>Diritto di chiamata: € {{ number_format((float)($summary['callout_fee'] ?? 0), 2, ',', '.') }} (include {{ (int)($summary['callout_included_minutes'] ?? 0) }} min).</p>
        <p>Minuti oltre inclusi: <strong>{{ (int)($summary['billed_minutes'] ?? 0) }} min</strong> (tariffa € {{ number_format((float)($summary['hourly_rate'] ?? 0), 2, ',', '.') }}/h).</p>
    @endif

    @if($invoice)
        <h3>Fattura</h3>
        <p>È stata creata una bozza di fattura collegata al ticket (ID: {{ $invoice->id }}).</p>
    @endif

    <p>Cordiali saluti,</p>
    <p>{{ config('app.name') }}</p>
</body>
</html>
