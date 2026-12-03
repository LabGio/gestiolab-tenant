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
        <div class="col-12"><button class="btn btn-primary" type="submit">Crea azienda</button></div>
    </form>

    <h2 class="h5">Aziende</h2>
    <ul class="list-group">
        @forelse ($tenants as $tenant)
            <li class="list-group-item">{{ $tenant->name }} — {{ $tenant->status === 'active' ? 'Attiva' : 'Sospesa' }}</li>
        @empty
            <li class="list-group-item">Nessuna azienda presente.</li>
        @endforelse
    </ul>
    <a class="btn btn-outline-secondary mt-3" href="{{ route('platform.audit') }}">Registro audit</a>
</main>
</body>
</html>
