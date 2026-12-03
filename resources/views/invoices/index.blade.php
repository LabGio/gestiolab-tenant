@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-receipt me-2"></i>Fatture</h1>
        <div class="d-flex align-items-center" style="gap: .5rem;">
            <a href="{{ route('invoices.create2') }}" class="btn btn-primary">
                <i class="bi bi-upc-scan"></i> Nuova (Barcode)
            </a>
            <a href="{{ route('invoices.create') }}" class="btn btn-outline-primary">
                <i class="bi bi-plus-circle"></i> Nuova Fattura
            </a>
        </div>
    </div>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'issued' => 'Emessa',
            'sent' => 'Inviata',
            'partially_paid' => 'Parzialmente pagata',
            'paid' => 'Pagata',
        ];

        $status_color = [
            'draft' => 'text-warning',
            'issued' => 'text-primary',
            'sent' => 'text-primary',
            'partially_paid' => 'text-warning',
            'paid' => 'text-success',
        ];
    @endphp

    <div class="mb-3">
        <form method="GET" action="{{ route('invoices.index') }}" class="d-flex align-items-center flex-wrap" style="gap: .5rem;">
            <input type="search" name="search" placeholder="Cerca... (numero, cliente, stato)" value="{{ request('search') }}" class="form-control" style="max-width: 360px;">

            <label for="fatturapa" class="mb-0">FatturaPA:</label>
            <select name="fatturapa" id="fatturapa" onchange="this.form.submit()" class="form-select" style="width: auto;">
                <option value="" {{ request('fatturapa') ? '' : 'selected' }}>Tutte</option>
                @if((bool) app(\App\Services\TenantFeatures::class)->enabled('fatturapa_send'))
                    <option value="to_send" {{ request('fatturapa') === 'to_send' ? 'selected' : '' }}>Da inviare</option>
                @endif
                <option value="sent_any" {{ request('fatturapa') === 'sent_any' ? 'selected' : '' }}>Inviate (tutte)</option>
                <option value="pending_notifications" {{ request('fatturapa') === 'pending_notifications' ? 'selected' : '' }}>Notifiche pendenti</option>
                <option value="receipt_available" {{ request('fatturapa') === 'receipt_available' ? 'selected' : '' }}>Ricevuta disponibile</option>
                <option value="error" {{ request('fatturapa') === 'error' ? 'selected' : '' }}>Errore</option>
                <option value="accepted" {{ request('fatturapa') === 'accepted' ? 'selected' : '' }}>Accettate</option>
                <option value="notified" {{ request('fatturapa') === 'notified' ? 'selected' : '' }}>Consegnate</option>
                <option value="rejected" {{ request('fatturapa') === 'rejected' ? 'selected' : '' }}>Rifiutate</option>
                <option value="discarded" {{ request('fatturapa') === 'discarded' ? 'selected' : '' }}>Scartate</option>
                <option value="sent" {{ request('fatturapa') === 'sent' ? 'selected' : '' }}>Inviate (in attesa)</option>
            </select>

            <label for="per_page" class="mb-0">Elementi per pagina:</label>
            <select name="per_page" onchange="this.form.submit()" class="form-select" style="width: auto;">
                <option value="5" {{ request('per_page') == 5 ? 'selected' : '' }}>5</option>
                <option value="10" {{ request('per_page') == 10 || !request('per_page') ? 'selected' : '' }}>10</option>
                <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25</option>
                <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
            </select>
            <button type="submit" class="btn btn-outline-primary">
                <i class="bi bi-search"></i> Cerca
            </button>
            <a href="{{ route('invoices.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-x-circle"></i> Reset
            </a>
        </form>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
        <table class="table table-striped mb-0" style="table-layout: fixed;">
        <thead>
            <tr>
                <th style="width: 50px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                    @if(request('sort') == 'id')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 140px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'invoice_number','direction' => (request('sort')=='invoice_number' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Numero</a>
                    @if(request('sort') == 'invoice_number')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 150px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'customer','direction' => (request('sort')=='customer' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Cliente</a>
                    @if(request('sort') == 'customer')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 120px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'invoice_date','direction' => (request('sort')=='invoice_date' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Data</a>
                    @if(request('sort') == 'invoice_date')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 100px;">Totale</th>
                <th style="width: 100px;">
                    <a href="{{ route('invoices.index', array_merge(request()->query(), ['sort' => 'status','direction' => (request('sort')=='status' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Stato</a>
                    @if(request('sort') == 'status')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 250px;text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoices as $invoice)
            <tr>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $invoice->id }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $invoice->invoice_number }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($invoice->customer)->company_name }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $invoice->invoice_date ? $invoice->invoice_date->format('d/m/Y') : '' }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <span class="order-total" style="font-size:1.15rem; font-weight:700; color:#000;">€ {{ number_format($invoice->total, 2, ',', '.') }}</span>
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <i class="bi bi-circle-fill me-1 {{ $status_color[$invoice->status] ?? 'text-secondary' }}" style="font-size: .55rem; vertical-align: middle;"></i>
                    {{ $status_it[$invoice->status] ?? $invoice->status }}

                    @if($invoice->isSentToFatturapa())
                        @php
                            $fpaStatus = $invoice->fatturapa_status ?: 'sent';

                            $latestNotif = $invoice->latestFatturapaNotification;
                            if (in_array($fpaStatus, ['draft', 'sent'], true) && $latestNotif) {
                                $data = is_array($latestNotif->notification_data) ? $latestNotif->notification_data : [];
                                $rowKey = (string) (data_get($data, 'RowKey') ?? '');
                                $descr = (string) (data_get($data, 'Descrizione') ?? ($latestNotif->description ?? ''));
                                $descrLower = mb_strtolower($descr);

                                if ($rowKey !== '' && str_contains($rowKey, '_RC_')) {
                                    $fpaStatus = 'notified';
                                } elseif ($descrLower !== '' && str_contains($descrLower, 'scarto')) {
                                    $fpaStatus = 'discarded';
                                } elseif ($descrLower !== '' && str_contains($descrLower, 'rifiut')) {
                                    $fpaStatus = 'rejected';
                                }
                            }

                            $fpaIcon = match ($fpaStatus) {
                                'accepted' => 'bi-cloud-check text-success',
                                'rejected' => 'bi-cloud-slash text-danger',
                                'discarded' => 'bi-cloud-slash text-danger',
                                'error' => 'bi-cloud-exclamation text-danger',
                                default => 'bi-cloud text-primary',
                            };

                            $fpaBadge = match ($fpaStatus) {
                                'accepted' => ['bg-success', 'SDI: RICEVUTA'],
                                'notified' => ['bg-success', 'SDI: CONSEGNATA'],
                                'rejected' => ['bg-danger', 'SDI: SCARTATA'],
                                'discarded' => ['bg-danger', 'SDI: SCARTATA'],
                                default => [null, null],
                            };
                        @endphp
                        <span class="ms-2" title="FatturaPA: {{ strtoupper($fpaStatus) }}">
                            <i class="bi {{ $fpaIcon }}"></i>
                        </span>
                        @if($fpaBadge[0])
                            <span class="badge {{ $fpaBadge[0] }} ms-2">{{ $fpaBadge[1] }}</span>
                        @endif
                    @else
                        <span class="ms-2" title="FatturaPA: DA INVIARE">
                            <i class="bi bi-cloud-arrow-up text-muted"></i>
                        </span>
                    @endif
                </td>
                <td style="text-align: right;">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-three-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end action-menu">
                            <li>
                                <a class="dropdown-item action-item action-view" href="{{ route('invoices.show', $invoice) }}">
                                    <i class="bi bi-eye"></i> Visualizza
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item action-item action-edit" href="{{ route('invoices.edit', $invoice) }}">
                                    <i class="bi bi-pencil"></i> Modifica
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item action-item action-pdf" href="{{ route('invoices.pdf', $invoice) }}" target="_blank" rel="noopener">
                                    <i class="bi bi-file-pdf"></i> Scarica PDF
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="{{ route('invoices.credit-notes.create', $invoice) }}">
                                    <i class="bi bi-arrow-return-left"></i> Crea Nota di Credito
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item action-item action-xml" href="{{ route('invoices.generate_xml', $invoice) }}">
                                    <i class="bi bi-file-earmark-code"></i> Genera XML (Fattura Elettronica)
                                </a>
                            </li>

                            <li><hr class="dropdown-divider"></li>

                            <li>
                                <a class="dropdown-item" href="{{ route('notifications.index', ['invoice_id' => $invoice->id]) }}">
                                    <i class="bi bi-bell"></i> Notifiche SDI
                                </a>
                            </li>

                            @if($invoice->canSendToFatturapa() && (bool) app(\App\Services\TenantFeatures::class)->enabled('fatturapa_send'))
                                <li>
                                    <form action="{{ route('fatturapa.send', $invoice) }}" method="POST" onsubmit="return confirm('{{ $invoice->isDiscardedByFatturapa() ? 'La fattura verra reinviata a FatturaPA con i dati aggiornati. Continuare?' : 'Inviare la fattura a FatturaPA?' }}')">
                                        @csrf
                                        <button type="submit" class="dropdown-item">
                                            <i class="bi {{ $invoice->isDiscardedByFatturapa() ? 'bi-arrow-repeat' : 'bi-send' }}"></i>
                                            {{ $invoice->isDiscardedByFatturapa() ? 'Correggi e reinvia' : 'Invia a FatturaPA' }}
                                        </button>
                                    </form>
                                </li>
                            @else
                                <li>
                                    <a class="dropdown-item" href="{{ route('invoices.show', $invoice) }}#fatturapa">
                                        <i class="bi bi-cloud-check"></i> Stato invio SDI
                                    </a>
                                </li>
                            @endif

                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('invoices.destroy', $invoice) }}" method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questa fattura?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="dropdown-item action-item action-delete">
                                        <i class="bi bi-trash"></i> Elimina
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
        </div>
    </div>

    <div class="d-flex justify-content-center mt-3">{{ $invoices->appends(request()->query())->links('pagination::bootstrap-5') }}</div>
</div>

@endsection
