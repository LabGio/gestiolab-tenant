<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registro audit</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<main class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3">Registro audit</h1>
        <a href="{{ route('platform.index') }}" class="btn btn-outline-secondary">Indietro</a>
    </div>
    <div class="table-responsive">
        <table class="table table-striped">
            <thead>
                <tr><th>Data</th><th>Azienda</th><th>Livello</th><th>Evento</th><th>Attore</th><th>Oggetto</th></tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td>{{ $log->created_at }}</td>
                        <td>{{ $log->tenant_id ?? 'Piattaforma' }}</td>
                        <td>{{ $log->level }}</td>
                        <td>{{ $log->message }}</td>
                        <td>{{ $log->actor_type ?? '—' }} {{ $log->actor_id ?? '' }}</td>
                        <td>{{ $log->model_type ?? '—' }} {{ $log->model_id ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">Nessun evento registrato.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $logs->links() }}
</main>
</body>
</html>
