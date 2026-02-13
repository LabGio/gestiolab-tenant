@extends('layouts.app')

@section('content')
@php
    $statusLabels = [
        'pending' => 'Pending',
        'processed' => 'Processed',
        'failed' => 'Failed',
    ];
@endphp

<div class="container">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <div class="text-muted small">
                <a href="{{ route('passive-invoices.dashboard') }}" class="text-decoration-none">Fatture passive</a>
                <span class="mx-1">/</span>
                <span>Notifiche (Pool)</span>
            </div>
            <h1 class="mb-0"><i class="bi bi-bell me-2"></i>Notifiche (Pool)</h1>
            <div class="text-muted">Gestione backlog notifiche passive/attive scaricate dal Pool</div>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            <form method="POST" action="{{ route('passive-invoices.download-notifications') }}">
                @csrf
                <button type="submit" class="btn btn-primary" onclick="return confirm('Eseguire polling e scaricare notifiche dal Pool?')">
                    <i class="bi bi-arrow-repeat me-1"></i> Poll Pool
                </button>
            </form>
            <form method="POST" action="{{ route('passive-invoices.download-notification-files') }}">
                @csrf
                <button type="submit" class="btn btn-outline-info" onclick="return confirm('Scaricare file da Pool via URI? (max 10)')">
                    <i class="bi bi-file-earmark-arrow-down me-1"></i> Scarica file (URI)
                </button>
            </form>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('passive-invoices.notifications') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label mb-1">Cerca</label>
                    <input type="text" name="search" class="form-control" value="{{ $search }}" placeholder="ID, file, descrizione, tipo...">
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label mb-1">Stato</label>
                    <select name="status" class="form-select">
                        <option value="">Tutti</option>
                        @foreach(['pending','processed','failed'] as $st)
                            <option value="{{ $st }}" {{ (string)$status === (string)$st ? 'selected' : '' }}>{{ $statusLabels[$st] ?? $st }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label mb-1">Direzione</label>
                    <select name="direction" class="form-select">
                        <option value="">Tutte</option>
                        <option value="A" {{ (string)$direction === 'A' ? 'selected' : '' }}>Passivo (A)</option>
                        <option value="V" {{ (string)$direction === 'V' ? 'selected' : '' }}>Attivo (V)</option>
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label mb-1">File</label>
                    <select name="has_file" class="form-select">
                        <option value="">Tutti</option>
                        <option value="1" {{ (string)$hasFile === '1' ? 'selected' : '' }}>Con file</option>
                        <option value="0" {{ (string)$hasFile === '0' ? 'selected' : '' }}>Senza file</option>
                    </select>
                </div>

                <div class="col-6 col-md-2 d-flex gap-2">
                    <button class="btn btn-primary w-100" type="submit">
                        <i class="bi bi-search me-1"></i> Filtra
                    </button>
                    <a class="btn btn-outline-secondary" href="{{ route('passive-invoices.notifications') }}">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            @if(($notifications ?? collect())->count())
                <div class="table-responsive">
                    <table class="table table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Descrizione</th>
                                <th style="width: 120px;">Tipo</th>
                                <th style="width: 90px;">Dir</th>
                                <th style="width: 110px;">Stato</th>
                                <th style="width: 170px;">Ricevuta</th>
                                <th style="width: 120px;">File</th>
                                <th style="width: 1%; white-space: nowrap;">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($notifications as $n)
                                @php
                                    $dir = str_contains((string)$n->fatturapa_notification_id, '-A-') ? 'A' : (str_contains((string)$n->fatturapa_notification_id, '-V-') ? 'V' : '-');
                                    $hasFilePath = !empty($n->file_path);
                                    $uri = data_get($n->notification_data, 'URI');
                                    $hasUri = is_string($uri) && trim($uri) !== '';
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $n->description ?: 'Notifica' }}</div>
                                        <div class="text-muted small">ID: {{ $n->fatturapa_notification_id ?? '-' }}</div>
                                        @if($n->file_name)
                                            <div class="text-muted small">File: {{ $n->file_name }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $n->notification_type ?? '-' }}</td>
                                    <td><span class="badge {{ $dir === 'A' ? 'bg-info' : ($dir === 'V' ? 'bg-primary' : 'bg-secondary') }}">{{ $dir }}</span></td>
                                    <td>
                                        <span class="badge {{ $n->status === 'pending' ? 'bg-warning text-dark' : ($n->status === 'processed' ? 'bg-success' : 'bg-danger') }}">
                                            {{ strtoupper($n->status) }}
                                        </span>
                                    </td>
                                    <td>{{ $n->received_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        @if($hasFilePath)
                                            <span class="badge bg-success">OK</span>
                                        @else
                                            <span class="badge bg-secondary">NO</span>
                                        @endif
                                    </td>
                                    <td class="text-nowrap">
                                        <a href="{{ route('passive-invoices.notification-detail', $n) }}" class="btn btn-sm btn-outline-primary" title="Dettaglio">
                                            <i class="bi bi-eye"></i>
                                        </a>

                                        @if(!$hasFilePath && $hasUri)
                                            <form method="POST" action="{{ route('passive-invoices.notifications.fetch-file', $n) }}" class="d-inline">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-info" onclick="return confirm('Scaricare e salvare il file dal Pool (URI) per questa notifica?')" title="Scarica da Pool (URI)">
                                                    <i class="bi bi-cloud-arrow-down"></i>
                                                </button>
                                            </form>
                                        @endif

                                        @if($hasFilePath)
                                            <a href="{{ route('passive-invoices.notifications.download-file', $n) }}" class="btn btn-sm btn-outline-secondary" title="Scarica file">
                                                <i class="bi bi-download"></i>
                                            </a>
                                        @endif

                                        @if($n->status === 'pending')
                                            <form method="POST" action="{{ route('passive-invoices.notifications.mark-processed', $n) }}" class="d-inline">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-success" onclick="return confirm('Marcare come processata?')" title="Marca processata">
                                                    <i class="bi bi-check2"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-center mt-3">
                    {{ $notifications->appends(request()->query())->links('pagination::bootstrap-5') }}
                </div>
            @else
                <div class="text-muted">Nessuna notifica trovata con i filtri selezionati.</div>
            @endif
        </div>
    </div>
</div>
@endsection
