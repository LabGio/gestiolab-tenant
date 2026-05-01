<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <title>Reminder impegno agenda</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.5;">
    <h1 style="font-size: 20px; margin-bottom: 16px;">Reminder impegno agenda</h1>

    <p>Hai un impegno in agenda con reminder attivo.</p>

    <table cellpadding="8" cellspacing="0" border="0" style="border-collapse: collapse; margin: 16px 0; width: 100%; max-width: 680px;">
        <tr>
            <td style="width: 180px; font-weight: bold;">Cliente</td>
            <td>{{ $agendaItem->customer_display_name ?: 'Non specificato' }}</td>
        </tr>
        <tr>
            <td style="font-weight: bold;">Motivo</td>
            <td>{{ $agendaItem->reason }}</td>
        </tr>
        <tr>
            <td style="font-weight: bold;">Data e ora</td>
            <td>{{ optional($agendaItem->scheduled_at)->format('d/m/Y H:i') }}</td>
        </tr>
        @if($agendaItem->due_at)
            <tr>
                <td style="font-weight: bold;">Scadenza</td>
                <td>{{ $agendaItem->due_at->format('d/m/Y H:i') }}</td>
            </tr>
        @endif
        @if($dueAt)
            <tr>
                <td style="font-weight: bold;">Reminder attivato alle</td>
                <td>{{ $dueAt->format('d/m/Y H:i') }}</td>
            </tr>
        @endif
        <tr>
            <td style="font-weight: bold;">Visibilita</td>
            <td>{{ $agendaItem->visibility_label }}</td>
        </tr>
    </table>

    @if($agendaItem->notes)
        <p><strong>Note</strong><br>{{ $agendaItem->notes }}</p>
    @endif

    <p style="margin-top: 20px; color: #6b7280;">Messaggio generato automaticamente da {{ config('app.name') }}.</p>
</body>
</html>
