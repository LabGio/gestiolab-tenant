<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notifiche FatturaPA da verificare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<main class="container py-4">
    <h1 class="h3">Notifiche FatturaPA senza documento</h1>
    <p>Vendite e notifiche di direzione incerta senza documento collegato richiedono verifica. La presenza in questo elenco non identifica necessariamente un errore.</p>
    <p><a href="{{ route('platform.index') }}">Torna alla piattaforma</a></p>
    <table class="table">
        <thead><tr><th>Azienda</th><th>ID notifica</th><th>Ricevuta</th><th>Stato</th></tr></thead>
        <tbody>
        @forelse ($notifications as $notification)
            <tr>
                <td>{{ $notification->tenant?->name ?? 'Azienda non disponibile' }}</td>
                <td>{{ $notification->id }}</td>
                <td>{{ $notification->received_at?->format('d/m/Y H:i') ?? '-' }}</td>
                <td>{{ $notification->status }}</td>
            </tr>
        @empty
            <tr><td colspan="4">Nessuna notifica da verificare.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $notifications->links() }}
</main>
</body>
</html>
