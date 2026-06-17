@extends('layouts.app')

@section('title', 'Notifiche')

@section('content')
@php
    $statusLabels = [
        'pending' => 'In sospeso',
        'processed' => 'Processata',
        'failed' => 'Fallita',
    ];

    $statusBadgeLabels = [
        'pending' => 'IN SOSPESO',
        'processed' => 'PROCESSATA',
        'failed' => 'FALLITA',
    ];
@endphp

<style>
    .notifications-table {
        min-width: 980px;
    }

    .notifications-table thead th {
        font-size: 0.78rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #5c6b7a;
        background: #f8fafc;
        vertical-align: middle;
    }

    .notifications-table .description-heading {
        font-size: 0.82rem;
        letter-spacing: 0.06em;
        color: #486581;
        background: #eef6ff;
    }

    .notifications-table .description-cell {
        padding: 0.85rem 1.25rem;
        background: linear-gradient(180deg, #fbfdff 0%, #f4f8fc 100%);
        color: #243b53;
    }

    .notifications-table .description-summary {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.65rem 1rem;
        line-height: 1.45;
    }

    .notifications-table .description-title {
        font-size: 1rem;
        font-weight: 700;
        color: #102a43;
    }

    .notifications-table .description-item {
        display: inline-flex;
        align-items: baseline;
        gap: 0.35rem;
        font-size: 0.95rem;
    }

    .notifications-table .description-item-label {
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #7b8794;
    }

    .notifications-table .description-item-value {
        font-weight: 600;
        color: #243b53;
    }

    .notifications-table .description-note {
        display: inline-flex;
        align-items: center;
        margin-left: 0.15rem;
        color: #7b8794;
    }

    .notifications-table .cell-label {
        display: block;
        margin-bottom: 0.3rem;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #7b8794;
    }

    .notifications-table td {
        vertical-align: middle;
    }
</style>

<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">

        <h1 class="mb-0"><i class="bi bi-bell me-2"></i>Notifiche</h1>
        <div class="d-flex gap-2 flex-wrap">
             <form method="POST" action="{{ route('passive-invoices.download-notifications') }}">
                @csrf
                <button type="submit" class="btn btn-primary" onclick="return confirm('Eseguire polling e scaricare tutte le notifiche dal Pool FatturaPA?')">
                    <i class="bi bi-bell"></i> Scarica nuove notifiche
                </button>
            </form>

            <form method="POST" action="{{ route('passive-invoices.download-notification-files') }}">
                @csrf
                <button type="submit" class="btn btn-outline-info" onclick="return confirm('Scaricare i file collegati alle notifiche passive usando la URI del Pool? (max 10)')">
                    <i class="bi bi-file-earmark-arrow-down"></i> Scarica XML fatture
                </button>
            </form>
            <a href="{{ route('invoices.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-receipt me-1"></i> Fatture
            </a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('notifications.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label mb-1">Cerca</label>
                    <input type="text" name="search" class="form-control" placeholder="ID, fornitore, descrizione, file, tipo..." value="{{ $search ?? '' }}">
                </div>

                <div class="col-12 col-md-2">
                    <label class="form-label mb-1">Categoria</label>
                    <select name="category" class="form-select">
                        <option value="" {{ empty($category) ? 'selected' : '' }}>Tutte</option>
                        <option value="ricezione" {{ (string) ($category ?? '') === 'ricezione' ? 'selected' : '' }}>Ricezione</option>
                        <option value="metadati" {{ (string) ($category ?? '') === 'metadati' ? 'selected' : '' }}>MetaDati</option>
                    </select>
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label mb-1">Stato</label>
                    <select name="status" class="form-select">
                        <option value="">Tutti</option>
                        @foreach(['pending','processed','failed'] as $st)
                            <option value="{{ $st }}" {{ (string) ($status ?? '') === (string) $st ? 'selected' : '' }}>{{ $statusLabels[$st] ?? $st }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-2">
                    <label class="form-label mb-1">Per pagina</label>
                    <input type="number" min="5" max="200" step="5" name="per_page" class="form-control" value="{{ (int) ($perPage ?? 50) }}">
                </div>

                <div class="col-12 col-md-2 d-flex gap-2">
                    <button class="btn btn-primary w-100" type="submit">
                        <i class="bi bi-search me-1"></i> Cerca
                    </button>
                    <a class="btn btn-outline-secondary" href="{{ route('notifications.index') }}">Azzera</a>
                </div>
            </form>

            <div class="d-flex flex-wrap gap-2 mt-3">
                <span class="badge bg-info text-dark">Acquisto/Ricezione in sospeso: {{ (int) data_get($stats ?? [], 'purchase_receipts_pending', 0) }}</span>
                <span class="badge bg-primary">Vendita/Metadati in sospeso: {{ (int) data_get($stats ?? [], 'sale_metadata_pending', 0) }}</span>
                <span class="badge bg-secondary">Altre in sospeso: {{ (int) data_get($stats ?? [], 'other_pending', 0) }}</span>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">


            @if(($notifications ?? collect())->count())
                <div class="table-responsive">
                    <table class="table align-middle mb-0 notifications-table">
                        <tbody>
                            @foreach($notifications as $n)
                                @php
                                    $dir = data_get($n->notification_data, 'Direzione') ?? data_get($n->notification_data, 'Direction') ?? '-';
                                    $tipo = data_get($n->notification_data, 'Tipo') ?? data_get($n->notification_data, 'Type') ?? ($n->notification_type ?? '-');

                                    $meta = $n->purchaseMetadata;
                                    $isPurchaseReceipt = ((string) $dir === 'Acquisto' && (string) $tipo === 'Ricezione');
                                    $tipoLabel = ($isPurchaseReceipt && $meta) ? 'Ricezione + Metadati' : $tipo;

                                    $ri = $n->receivedInvoice;
                                    $parsed = is_array($n->parsed_document ?? null) ? $n->parsed_document : null;

                                    $notificationSupplier = collect([
                                        data_get($n->notification_data, 'Denominazione'),
                                        data_get($n->notification_data, 'denominazione'),
                                        data_get($n->notification_data, 'CedentePrestatore.DatiAnagrafici.Anagrafica.Denominazione'),
                                        data_get($n->notification_data, 'CedentePrestatore.Anagrafica.Denominazione'),
                                        data_get($n->notification_data, 'DatiMittente.Anagrafica.Denominazione'),
                                        data_get($n->notification_data, 'supplier_name'),
                                    ])->first(function ($value) {
                                        return is_string($value) && trim($value) !== '';
                                    });

                                    $fornitore = $ri
                                        ? ($ri->supplier_name ?: (optional($ri->supplier)->company_name ?: '-'))
                                        : (data_get($parsed, 'supplier_name') ?: ($notificationSupplier ?: '-'));

                                    $numeroDocumento = $ri
                                        ? ($ri->invoice_number ?: ('#' . $ri->id))
                                        : (data_get($parsed, 'invoice_number') ?: '-');

                                    $parsedTot = data_get($parsed, 'total');
                                    $totaleDocumento = $ri
                                        ? ('€ ' . number_format((float) ($ri->total ?? 0), 2, ',', '.'))
                                        : (is_numeric($parsedTot) ? ('€ ' . number_format((float) $parsedTot, 2, ',', '.')) : '-');

                                    $hasFilePath = !empty($n->file_path);
                                    $uri = data_get($n->notification_data, 'URI');
                                    $hasUri = is_string($uri) && trim($uri) !== '';
                                    $alreadyLinked = !empty($n->received_invoice_id);

                                    $hasSupplier = ($fornitore !== '-');
                                    $hasSummary = ($hasSupplier && $numeroDocumento !== '-' && $totaleDocumento !== '-');
                                @endphp
                                <tr class="table-light">
                                    <td colspan="7" class="description-cell">
                                        <div class="description-summary">
                                            <span class="description-title">{{ $isPurchaseReceipt ? 'Documento Ricevuto' : ($n->description ?: 'Notifica') }}</span>
                                            <span class="description-item">
                                                <span class="description-item-label">Fornitore</span>
                                                <span class="description-item-value">{{ $fornitore }}</span>
                                            </span>
                                            <span class="description-item">
                                                <span class="description-item-label">N.</span>
                                                <span class="description-item-value">{{ $numeroDocumento }}</span>
                                            </span>
                                            <span class="description-item">
                                                <span class="description-item-label">Totale</span>
                                                <span class="description-item-value">{{ $totaleDocumento }}</span>
                                            </span>
                                            @if($isPurchaseReceipt && !$hasSummary)
                                                <span class="description-note">
                                                    <i class="bi bi-info-circle"
                                                       title="Il fornitore viene mostrato appena disponibile nei dati della notifica. Numero documento e totale vengono letti dal file della fattura dopo lo scaricamento dal Pool (URI). Se il file è .p7m viene convertito in XML automaticamente."></i>
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <span class="cell-label">Direzione</span>
                                        {{ $dir }}
                                    </td>
                                    <td>
                                        <span class="cell-label">Tipo</span>
                                        {{ $tipoLabel }}
                                    </td>
                                    <td>
                                        <span class="cell-label">Stato</span>
                                        <span class="badge {{ $n->status === 'pending' ? 'bg-warning text-dark' : ($n->status === 'processed' ? 'bg-success' : 'bg-danger') }}">
                                            {{ $statusBadgeLabels[$n->status ?? ''] ?? strtoupper((string) $n->status) }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="cell-label">Ricevuta</span>
                                        {{ $n->received_at?->format('d/m/Y H:i') ?? '-' }}
                                    </td>
                                    <td>
                                        <span class="cell-label">File</span>
                                        @if($hasFilePath)
                                            <span class="badge bg-success">OK</span>
                                        @else
                                            <span class="badge bg-secondary">NO</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="cell-label">Documento</span>
                                        @if($n->receivedInvoice)
                                            <div>
                                                <span class="badge bg-success">Passiva</span>
                                                <a href="{{ route('passive-invoices.show', $n->receivedInvoice) }}" class="text-decoration-none ms-1">
                                                    {{ $n->receivedInvoice->invoice_number ?: ('#' . $n->receivedInvoice->id) }}
                                                </a>
                                            </div>
                                        @endif
                                        @if($n->invoice)
                                            <div class="mt-1">
                                                <span class="badge bg-primary">Vendita</span>
                                                <a href="{{ route('invoices.show', $n->invoice) }}#fatturapa" class="text-decoration-none ms-1">
                                                    {{ $n->invoice->invoice_number }}
                                                </a>
                                            </div>
                                        @endif
                                        @if($n->creditNote)
                                            <div class="mt-1">
                                                <span class="badge bg-primary">NC</span>
                                                <a href="{{ route('credit-notes.show', $n->creditNote) }}#fatturapa" class="text-decoration-none ms-1">
                                                    {{ $n->creditNote->credit_note_number ?: ('#' . $n->creditNote->id) }}
                                                </a>
                                            </div>
                                        @endif
                                        @if(!$n->receivedInvoice && !$n->invoice && !$n->creditNote)
                                            -
                                        @endif
                                    </td>
                                    <td class="text-nowrap">
                                        <span class="cell-label">Azioni</span>
                                        <a href="{{ route('notifications.show', $n) }}" class="btn btn-sm btn-outline-primary" title="Dettaglio">
                                            <i class="bi bi-eye"></i>
                                        </a>

                                        @if($n->receivedInvoice)
                                            <a href="{{ route('passive-invoices.show', $n->receivedInvoice) }}" class="btn btn-sm btn-outline-success" title="Apri fattura passiva">
                                                <i class="bi bi-check2-circle"></i>
                                            </a>
                                        @endif

                                        @if(!$hasFilePath && $hasUri)
                                            <form method="POST" action="{{ route('notifications.fetch-file', $n) }}" class="d-inline">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-info" onclick="return confirm('Scaricare e salvare il file dal Pool (URI) per questa notifica?')" title="Scarica da Pool (URI)">
                                                    <i class="bi bi-cloud-arrow-down"></i>
                                                </button>
                                            </form>
                                        @endif

                                        @if($hasFilePath)
                                            <a href="{{ route('notifications.download-file', $n) }}" class="btn btn-sm btn-outline-secondary" title="Scarica file">
                                                <i class="bi bi-download"></i>
                                            </a>
                                        @endif

                                        @if(!$alreadyLinked && ($n->status ?? null) === 'pending')
                                            <form method="POST" action="{{ route('notifications.import-received-invoice', $n) }}" class="d-inline">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-primary" onclick="return confirm('Creare la fattura passiva partendo da questa notifica Pool?')" title="Crea fattura passiva (bypass PAAL)">
                                                    <i class="bi bi-plus-circle"></i>
                                                </button>
                                            </form>
                                        @endif

                                        @if(($n->status ?? null) === 'pending')
                                            <form method="POST" action="{{ route('notifications.mark-processed', $n) }}" class="d-inline">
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

                @if(method_exists($notifications, 'links'))
                    <div class="d-flex justify-content-center mt-3">
                        {{ $notifications->appends(request()->query())->links('pagination::bootstrap-5') }}
                    </div>
                @endif
            @else
                <div class="text-muted">Nessuna notifica trovata con i filtri selezionati.</div>
            @endif
        </div>
    </div>
</div>
@endsection
