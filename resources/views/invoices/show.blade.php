@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Fattura</h1>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'issued' => 'Emessa',
            'sent' => 'Inviata',
            'partially_paid' => 'Parzialmente pagata',
            'paid' => 'Pagata',
        ];
        $paymentMethodOptions = [
            'bonifico' => 'Bonifico',
            'contanti' => 'Contanti',
            'carta' => 'Carta',
            'assegno' => 'Assegno',
            'sdd_rid' => 'SDD / RID',
            'altro' => 'Altro',
        ];
    @endphp
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Fattura {{ $invoice->invoice_number ?: ('bozza (ID ' . $invoice->id . ')') }}</h5>
            <p class="card-text"><strong>Numero Fattura:</strong> {{ $invoice->invoice_number }}</p>
            <p class="card-text"><strong>Cliente:</strong> {{ optional($invoice->customer)->company_name }}</p>
            @php
                $ship = $invoice->shippingAddress ?? null;
                $shipStreet = $ship ? trim(($ship->street ?? '') . (empty($ship->street_number) ? '' : ' ' . $ship->street_number)) : null;
                $shipCity = $ship ? trim(($ship->zip_code ?? '') . ' ' . ($ship->city ?? '')) : null;
                if ($ship && !empty($ship->province)) {
                    $shipCity = trim(($shipCity ?? '') . ' (' . strtoupper((string) $ship->province) . ')');
                }
                $shipLine = $ship ? implode(' — ', array_values(array_filter([
                    $shipStreet,
                    $ship->additional_info ? (string) $ship->additional_info : null,
                    $shipCity,
                ], fn($v) => $v !== null && trim((string)$v) !== ''))) : null;
            @endphp
            <p class="card-text"><strong>Indirizzo spedizione:</strong> {{ $shipLine ?: '-' }}</p>
            <p class="card-text"><strong>Modalità pagamento:</strong> {{ $invoice->paymentMethod?->name ?? $invoice->customer?->paymentMethod?->name ?? '-' }}</p>
            <p class="card-text"><strong>Data:</strong> {{ $invoice->invoice_date ? $invoice->invoice_date->format('d/m/Y') : '' }}</p>
            <p class="card-text"><strong>Totale:</strong>
                <span class="order-total" style="display:inline-block; font-size:1.6rem; font-weight:800; color:#000;">€ {{ number_format($invoice->total, 2, ',', '.') }}</span>
            </p>
            <p class="card-text"><strong>Tipo documento:</strong> {{ $invoice->isAdvance() ? 'TD02 - Acconto' : 'TD01 - Fattura' }}</p>
            <p class="card-text"><strong>Stato:</strong> {{ $status_it[$invoice->status] ?? $invoice->status }}</p>
            <p class="card-text"><strong>Stato SDI:</strong> {{ $invoice->sdi_state }}</p>

            @if($invoice->isAdvance())
                <p class="card-text"><strong>Importo acconto:</strong> € {{ number_format($invoice->advance_amount ?? $invoice->total, 2, ',', '.') }}</p>
                <p class="card-text"><strong>Residuo da incassare:</strong> € {{ number_format($invoice->getResidualAmount(), 2, ',', '.') }}</p>
            @elseif($invoice->isFinal())
                <p class="card-text"><strong>Totale fornitura (con acconti):</strong> € {{ number_format($invoice->getTotalWithAdvances(), 2, ',', '.') }}</p>
                <p class="card-text"><strong>Residuo fatturato:</strong> € {{ number_format($invoice->getResidualAmount(), 2, ',', '.') }}</p>
            @endif

            @if($invoice->isAdvance() && $invoice->finalInvoice)
                <p class="card-text"><strong>Fattura finale collegata:</strong>
                    <a href="{{ route('invoices.show', $invoice->finalInvoice) }}">{{ $invoice->finalInvoice->invoice_number ?: ('#'.$invoice->finalInvoice->id) }}</a>
                </p>
            @endif

            @if($invoice->advanceInvoices && $invoice->advanceInvoices->count())
                <p class="card-text"><strong>Acconti compensati:</strong>
                    @foreach($invoice->advanceInvoices as $adv)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('invoices.show', $adv) }}">
                            {{ $adv->invoice_number ?: ('#'.$adv->id) }}
                            (€ {{ number_format($adv->pivot->amount_used ?? 0, 2, ',', '.') }})
                        </a>
                    @endforeach
                </p>
            @endif

            @if($invoice->order)
                <p class="card-text"><strong>Ordine collegato:</strong>
                    <a href="{{ route('orders.show', $invoice->order) }}">{{ $invoice->order->order_number ?: ('#'.$invoice->order->id) }}</a>
                </p>
            @endif

            @if($invoice->ddts && $invoice->ddts->count())
                <p class="card-text"><strong>DDT inclusi:</strong>
                    @foreach($invoice->ddts as $ddt)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('ddts.show', $ddt) }}">
                            {{ $ddt->ddt_number ?: ('#'.$ddt->id) }}
                        </a>
                    @endforeach
                </p>
            @endif
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-body">
            @if(app(\App\Services\TenantFeatures::class)->enabled('accounting'))
                @php
                    $pnEmissione = $invoice->primaNote?->firstWhere('tipo', 'emissione_fattura_attiva');
                    $scadenzaAttiva = $invoice->scadenze?->sortByDesc('id')->first();
                    $residuoAttivo = $scadenzaAttiva ? (float)($scadenzaAttiva->residuo ?? 0) : null;
                @endphp

                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">Contabilita</div>
                    <div class="card-body">
                        <div class="mb-2">
                            <div class="text-muted small">Prima nota (emissione)</div>
                            @if($pnEmissione)
                                <a class="text-decoration-none fw-semibold" href="{{ route('accounting.prima-nota.show', $pnEmissione) }}">
                                    #{{ $pnEmissione->id }} · {{ $pnEmissione->data_registrazione?->format('d/m/Y') ?? 'N/D' }}
                                </a>
                            @else
                                <div class="text-muted">Non ancora registrata</div>
                            @endif
                        </div>

                        <div class="mb-3">
                            <div class="text-muted small">Scadenza</div>
                            @if($scadenzaAttiva)
                                <div class="fw-semibold">
                                    {{ $scadenzaAttiva->data_scadenza?->format('d/m/Y') ?? 'N/D' }} ·
                                    Residuo: € {{ number_format((float)($residuoAttivo ?? 0), 2, ',', '.') }}
                                </div>
                                <div class="text-muted small">Stato: {{ strtoupper($scadenzaAttiva->stato ?? 'N/D') }}</div>
                            @else
                                <div class="text-muted">Nessuna scadenza</div>
                            @endif
                        </div>

                        <div class="d-flex" style="gap: .5rem; flex-wrap: wrap;">
                            <a href="{{ route('accounting.prima-nota.index', ['search' => $invoice->invoice_number ?: $invoice->customer?->company_name]) }}" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-journal-text"></i> Prima nota
                            </a>
                            <a href="{{ route('accounting.scadenze.index', ['search' => $invoice->invoice_number ?: $invoice->customer?->company_name]) }}" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-calendar-check"></i> Scadenze
                            </a>
                            <a href="{{ route('accounting.pagamenti.index', ['search' => $invoice->invoice_number ?: $invoice->customer?->company_name]) }}" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-cash-coin"></i> Incassi
                            </a>
                        </div>
                    </div>
                </div>
            @endif

            <h5 class="card-title">Scadenze</h5>
            @if($invoice->scadenze->isEmpty())
                <p class="text-muted mb-0">Nessuna scadenza generata per questa fattura.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Scadenza</th>
                                <th>Descrizione</th>
                                <th class="text-end">Importo</th>
                                <th class="text-end">Pagato</th>
                                <th class="text-end">Residuo</th>
                                <th>Stato</th>
                                @if(!$invoice->isAdvance())
                                    <th class="text-end">Azioni</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoice->scadenze as $scadenza)
                                @php
                                    $scadenzaBadge = match($scadenza->stato) {
                                        'paid' => 'bg-success',
                                        'partial' => 'bg-warning text-dark',
                                        'open' => 'bg-secondary',
                                        default => 'bg-light text-dark'
                                    };
                                    $scadenzaResiduo = (float) $scadenza->residuo;
                                @endphp
                                <tr>
                                    <td>{{ $scadenza->data_scadenza?->format('d/m/Y') ?? '-' }}</td>
                                    <td>{{ $scadenza->descrizione ?: '-' }}</td>
                                    <td class="text-end">€ {{ number_format((float) $scadenza->importo, 2, ',', '.') }}</td>
                                    <td class="text-end">€ {{ number_format((float) $scadenza->importo_pagato, 2, ',', '.') }}</td>
                                    <td class="text-end fw-semibold">€ {{ number_format($scadenzaResiduo, 2, ',', '.') }}</td>
                                    <td><span class="badge {{ $scadenzaBadge }}">{{ strtoupper((string) $scadenza->stato) }}</span></td>
                                    @if(!$invoice->isAdvance())
                                        <td class="text-end">
                                            @if($scadenza->stato !== 'paid' && $scadenzaResiduo > 0)
                                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#invoicePayModal{{ $scadenza->id }}">
                                                    <i class="bi bi-cash-coin"></i> Incassa
                                                </button>

                                                <div class="modal fade" id="invoicePayModal{{ $scadenza->id }}" tabindex="-1" aria-hidden="true">
                                                    <div class="modal-dialog modal-dialog-centered">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title">Registra incasso</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                            </div>
                                                            <form method="POST" action="{{ route('accounting.scadenze.pay', $scadenza) }}">
                                                                @csrf
                                                                <div class="modal-body">
                                                                    <div class="mb-3">
                                                                        <div class="text-muted small">Fattura</div>
                                                                        <div class="fw-semibold">{{ $invoice->invoice_number ?: ('#'.$invoice->id) }} · {{ $invoice->customer?->company_name ?? '—' }}</div>
                                                                        <div class="text-muted small">Scadenza {{ $scadenza->data_scadenza?->format('d/m/Y') ?? '-' }} · Residuo € {{ number_format($scadenzaResiduo, 2, ',', '.') }}</div>
                                                                    </div>

                                                                    <div class="row g-2">
                                                                        <div class="col-12 col-md-6">
                                                                            <label class="form-label">Data incasso</label>
                                                                            <input type="date" name="data_pagamento" class="form-control" value="{{ now()->toDateString() }}">
                                                                        </div>
                                                                        <div class="col-12 col-md-6">
                                                                            <label class="form-label">Importo</label>
                                                                            <input type="number" step="0.01" min="0.01" max="{{ number_format($scadenzaResiduo, 2, '.', '') }}" name="amount" class="form-control" value="{{ number_format($scadenzaResiduo, 2, '.', '') }}" required>
                                                                        </div>
                                                                        <div class="col-12 col-md-6">
                                                                            <label class="form-label">Metodo</label>
                                                                            <select name="metodo" class="form-select" required>
                                                                                <option value="" selected disabled>Seleziona il metodo...</option>
                                                                                @foreach($paymentMethodOptions as $methodValue => $methodLabel)
                                                                                    <option value="{{ $methodValue }}" {{ old('metodo') === $methodValue ? 'selected' : '' }}>{{ $methodLabel }}</option>
                                                                                @endforeach
                                                                            </select>
                                                                        </div>
                                                                        <div class="col-12 col-md-6">
                                                                            <label class="form-label">Strumento</label>
                                                                            <select name="strumento_conto_id" class="form-select" required>
                                                                                <option value="">Seleziona banca, cassa o altro mastrino...</option>
                                                                                @foreach(($conti ?? collect()) as $conto)
                                                                                    <option value="{{ $conto->id }}" data-hint="{{ $conto->select_hint }}" {{ (string) old('strumento_conto_id') === (string) $conto->id ? 'selected' : '' }}>
                                                                                        {{ $conto->select_label }}
                                                                                    </option>
                                                                                @endforeach
                                                                            </select>
                                                                        </div>
                                                                        <div class="col-12">
                                                                            <label class="form-label">Riferimento</label>
                                                                            <input type="text" name="riferimento" class="form-control" placeholder="CRO / TRN / nota...">
                                                                        </div>
                                                                        <div class="col-12">
                                                                            <label class="form-label">Note</label>
                                                                            <textarea name="note" class="form-control" rows="2"></textarea>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annulla</button>
                                                                    <button type="submit" class="btn btn-primary" onclick="return confirm('Registrare l\'incasso?')">
                                                                        <i class="bi bi-check2"></i> Conferma
                                                                    </button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    @if($invoice->isAdvance())
        <div class="card mt-4 mb-3">
            <div class="card-body">
                <h5 class="card-title">Registra pagamento acconto</h5>
                <form method="POST" action="{{ route('invoices.advance-payments.store', $invoice) }}" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-md-3">
                        <label for="payment_amount" class="form-label">Importo</label>
                        <input id="payment_amount" name="payment_amount" type="number" step="0.01" min="0.01" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label for="payment_date" class="form-label">Data pagamento</label>
                        <input id="payment_date" name="payment_date" type="date" class="form-control" value="{{ now()->toDateString() }}">
                    </div>
                    <div class="col-md-3">
                        <label for="payment_method" class="form-label">Metodo</label>
                        <select id="payment_method" name="payment_method" class="form-select" required>
                            <option value="" selected disabled>Seleziona il metodo...</option>
                            @foreach($paymentMethodOptions as $methodValue => $methodLabel)
                                <option value="{{ $methodValue }}" {{ old('payment_method') === $methodValue ? 'selected' : '' }}>{{ $methodLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="strumento_conto_id" class="form-label">Strumento</label>
                        <select id="strumento_conto_id" name="strumento_conto_id" class="form-select" required>
                            <option value="">Seleziona banca, cassa o altro mastrino...</option>
                            @foreach(($conti ?? collect()) as $conto)
                                <option value="{{ $conto->id }}" data-hint="{{ $conto->select_hint }}" {{ (string) old('strumento_conto_id') === (string) $conto->id ? 'selected' : '' }}>
                                    {{ $conto->select_label }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary">Registra</button>
                    </div>
                    <div class="col-md-6">
                        <label for="payment_reference" class="form-label">Riferimento</label>
                        <input id="payment_reference" name="payment_reference" type="text" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label for="payment_note" class="form-label">Note</label>
                        <textarea id="payment_note" name="payment_note" class="form-control" rows="2"></textarea>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="card mt-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="card-title mb-0">Storico incassi</h5>
                <span class="text-muted small">{{ $invoice->payments->count() }} movimenti</span>
            </div>

            @if($invoice->payments->isEmpty())
                <p class="text-muted mb-0">Nessun incasso registrato per questa fattura.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Metodo</th>
                                <th>Riferimento</th>
                                <th>Scadenza</th>
                                <th class="text-end">Importo</th>
                                <th class="text-end">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoice->payments->sortByDesc(fn ($payment) => optional($payment->data_pagamento)->timestamp ?? 0)->values() as $payment)
                                @php
                                    $linkedScadenza = $payment->scadenze->sortBy('data_scadenza')->first();
                                @endphp
                                <tr>
                                    <td>{{ $payment->data_pagamento?->format('d/m/Y') ?? '-' }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $paymentMethodOptions[$payment->metodo] ?? ($payment->metodo ?: '—') }}</div>
                                        <div class="text-muted small">{{ $payment->strumento ?: '—' }}</div>
                                    </td>
                                    <td>
                                        <div>{{ $payment->riferimento ?: '—' }}</div>
                                        @if($payment->note)
                                            <div class="text-muted small">{{ $payment->note }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($linkedScadenza)
                                            <div class="fw-semibold">{{ $linkedScadenza->data_scadenza?->format('d/m/Y') ?? '-' }}</div>
                                            <div class="text-muted small">{{ $linkedScadenza->descrizione ?: 'Scadenza collegata' }}</div>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-semibold">€ {{ number_format((float) $payment->importo, 2, ',', '.') }}</td>
                                    <td class="text-end">
                                        @if($payment->primaNota)
                                            <a href="{{ route('accounting.prima-nota.show', $payment->primaNota) }}" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-journal-text"></i> Prima nota
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <h3 class="mt-4">Elementi Fattura</h3>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Prodotto</th>
                <th>Quantità</th>
                <th>Prezzo</th>
                <th>Subtotale</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
            <tr>
                <td>
                    <div>{{ optional($item->product)->name }}</div>
                    @if($item->serials->count())
                        <div class="small text-muted">Seriali: {{ $item->serials->pluck('serial_number')->implode(', ') }}</div>
                    @endif
                </td>
                <td>{{ $item->quantity }}</td>
                <td>€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td>€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <h3 class="mt-4" id="fatturapa">FatturaPA</h3>
    @php
        $fatturapaBadgeClass = function (?string $status): string {
            return match ($status) {
                'sent' => 'bg-primary',
                'accepted' => 'bg-success',
                'discarded' => 'bg-danger',
                'rejected' => 'bg-danger',
                'notified' => 'bg-success',
                'error' => 'bg-danger',
                'needs_review' => 'bg-warning text-dark',
                default => 'bg-secondary',
            };
        };

        $fatturapaStatusLabels = [
            'draft' => 'Bozza',
            'sent' => 'Inviata',
            'accepted' => 'Ricevuta da SDI',
            'rejected' => 'Rifiutata',
            'notified' => 'Consegnata',
            'discarded' => 'Scartata',
            'error' => 'Errore',
            'needs_review' => 'Da verificare',
        ];

        $fpaStatus = $invoice->isSentToFatturapa() ? ($invoice->fatturapa_status ?: 'sent') : 'draft';
        $latestFatturapaNotification = !empty($fatturapaNotifications) && $fatturapaNotifications->count()
            ? $fatturapaNotifications->first()
            : null;

        $statusMessage = match ($fpaStatus) {
            'accepted' => 'SDI ha ricevuto correttamente la fattura. La consegna al destinatario puo ancora arrivare come notifica successiva.',
            'notified' => 'SDI ha confermato la consegna della fattura al destinatario.',
            'discarded' => 'SDI ha scartato la fattura. Controlla il dettaglio dell\'errore prima di un nuovo invio.',
            'rejected' => 'Il documento risulta rifiutato. Verifica l\'esito e gli eventuali dettagli presenti nella notifica.',
            'error' => 'La gestione FatturaPA segnala un errore da verificare.',
            'needs_review' => 'La notifica richiede una verifica prima di aggiornare lo stato della fattura.',
            'sent' => 'Fattura inviata a SDI. In attesa di esito o conferma di consegna.',
            default => null,
        };

        $statusAlertClass = match ($fpaStatus) {
            'accepted', 'notified' => 'alert-success',
            'discarded', 'rejected', 'error' => 'alert-danger',
            'needs_review' => 'alert-warning',
            'sent' => 'alert-info',
            default => 'alert-secondary',
        };

        $statusTimestampLabel = match ($fpaStatus) {
            'accepted' => 'Ricevuta da SDI il',
            'notified' => 'Consegnata il',
            'sent' => 'Inviata il',
            'discarded', 'rejected', 'error' => 'Ultimo esito il',
            default => null,
        };

        $statusTimestamp = match ($fpaStatus) {
            'accepted' => $invoice->fatturapa_accepted_at,
            'notified' => $invoice->fatturapa_notified_at,
            'sent' => $invoice->fatturapa_sent_at,
            'discarded', 'rejected', 'error' => $latestFatturapaNotification?->received_at,
            default => null,
        };
    @endphp

    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <div class="fw-semibold">Stato invio</div>
                    <div class="text-muted small">Gestione FatturaPA (ciclo attivo)</div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    @php $canSendToFatturapa = $invoice->canSendToFatturapa(); @endphp
                    <a href="{{ route('notifications.index', ['invoice_id' => $invoice->id]) }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-bell me-1"></i> Notifiche SDI
                    </a>

                    @if($canSendToFatturapa)
                        @if((bool) app(\App\Services\TenantFeatures::class)->enabled('fatturapa_send'))
                            <form method="POST" action="{{ route('fatturapa.send', $invoice) }}" onsubmit="return confirm('{{ $invoice->isDiscardedByFatturapa() ? 'La fattura verra reinviata a FatturaPA con i dati aggiornati. Continuare?' : 'Inviare la fattura a FatturaPA?' }}')">
                                @csrf
                                <button class="btn btn-sm {{ $invoice->isDiscardedByFatturapa() ? 'btn-warning' : 'btn-primary' }}" type="submit">
                                    <i class="bi {{ $invoice->isDiscardedByFatturapa() ? 'bi-arrow-repeat' : 'bi-send' }} me-1"></i>
                                    {{ $invoice->isDiscardedByFatturapa() ? 'Correggi e reinvia' : 'Invia a FatturaPA' }}
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('invoices.generate_xml', $invoice) }}" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-file-earmark-code me-1"></i> Genera XML (preview)
                        </a>
                    @else
                        <form method="POST" action="{{ route('fatturapa.check-status', $invoice) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-primary" type="submit">
                                <i class="bi bi-arrow-repeat me-1"></i> Aggiorna stato
                            </button>
                        </form>
                        <a href="{{ route('fatturapa.download-xml', $invoice) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-file-earmark-code me-1"></i> XML inviato
                        </a>
                        <a href="{{ route('fatturapa.download-receipt', $invoice) }}" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-file-earmark-text me-1"></i> Ricevuta
                        </a>
                    @endif
                </div>
            </div>

            <hr>

            <div class="row g-3">
                <div class="col-12 col-lg-6">
                    @if(!$invoice->isSentToFatturapa() && !(bool) app(\App\Services\TenantFeatures::class)->enabled('fatturapa_send'))
                        <div class="alert alert-warning">
                            <div class="fw-semibold">Invio a FatturaPA disabilitato</div>
                            <div class="small mb-0">Puoi comunque generare l’XML in preview.</div>
                        </div>
                    @endif

                    <div class="mb-2">
                        <div class="text-muted small">Stato FatturaPA</div>
                        @if($invoice->isSentToFatturapa())
                            <span class="badge {{ $fatturapaBadgeClass($fpaStatus) }}">
                                {{ $fatturapaStatusLabels[$fpaStatus] ?? strtoupper((string) $fpaStatus) }}
                            </span>
                        @else
                            <span class="badge bg-secondary">Da inviare</span>
                        @endif
                    </div>

                    @if($invoice->fatturapa_key)
                        <div class="mb-2">
                            <div class="text-muted small">Chiave FatturaPA</div>
                            <div class="font-monospace">{{ $invoice->fatturapa_key }}</div>
                        </div>
                    @endif

                    <div class="row g-2">
                        <div class="col-12 col-md-6">
                            <div class="text-muted small">Inviata il</div>
                            <div class="fw-semibold">{{ $invoice->fatturapa_sent_at?->format('d/m/Y H:i') ?? '-' }}</div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="text-muted small">Ricevuta da SDI il</div>
                            <div class="fw-semibold">{{ $invoice->fatturapa_accepted_at?->format('d/m/Y H:i') ?? '-' }}</div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="text-muted small">Consegnata il</div>
                            <div class="fw-semibold">{{ $invoice->fatturapa_notified_at?->format('d/m/Y H:i') ?? '-' }}</div>
                        </div>
                    </div>

                    @if($invoice->isSentToFatturapa() && $statusMessage)
                        <div class="alert {{ $statusAlertClass }} mt-3 mb-0">
                            <div class="fw-semibold mb-1">Esito SDI</div>
                            <div>{{ $statusMessage }}</div>
                            @if($statusTimestampLabel && $statusTimestamp)
                                <div class="small mt-2 mb-0">
                                    <strong>{{ $statusTimestampLabel }}:</strong>
                                    {{ $statusTimestamp->format('d/m/Y H:i') }}
                                </div>
                            @endif
                            @if($latestFatturapaNotification && !empty($latestFatturapaNotification->description))
                                <div class="small mt-2 mb-0">
                                    <strong>Ultima notifica:</strong>
                                    {{ $latestFatturapaNotification->description }}
                                </div>
                            @endif
                        </div>
                    @endif

                    @if(!empty($invoice->fatturapa_error_message))
                        <div class="alert alert-danger mt-3 mb-0">
                            <div class="fw-semibold">Errore invio / stato</div>
                            <div>{{ $invoice->fatturapa_error_message }}</div>
                        </div>
                    @endif
                </div>

                <div class="col-12 col-lg-6">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="fw-semibold">Notifiche recenti</div>
                        <a href="{{ route('notifications.index', ['invoice_id' => $invoice->id]) }}" class="btn btn-sm btn-outline-secondary">
                            Vedi tutte
                        </a>
                    </div>

                    @if(!empty($fatturapaNotifications) && $fatturapaNotifications->count())
                        <div class="table-responsive mt-2">
                            <table class="table table-sm table-striped align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Tipo</th>
                                        <th>Descrizione</th>
                                        <th style="width: 160px;">Ricevuta</th>
                                        <th style="width: 1%; white-space: nowrap;">Azioni</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($fatturapaNotifications as $n)
                                        <tr>
                                            <td>{{ $n->notification_type ?? '-' }}</td>
                                            <td>
                                                <div class="fw-semibold">{{ $n->description ?: 'Notifica' }}</div>
                                                <div class="text-muted small">{{ strtoupper($n->status ?? '-') }}</div>
                                            </td>
                                            <td>{{ $n->received_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                            <td>
                                                <a href="{{ route('notifications.show', $n) }}" class="btn btn-sm btn-outline-primary" title="Dettaglio notifica">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="text-muted mt-2">Nessuna notifica associata a questa fattura.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if(!empty($featureDdtFromInvoiceEnabled))
        <h3 class="mt-4">Crea DDT da Fattura</h3>

        @if(!empty($hasRemaining))
            <form method="POST" action="{{ route('invoices.ddts.store', $invoice) }}" class="card mb-4">
                @csrf
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Data DDT (opzionale)</label>
                            <input type="date" name="ddt_date" class="form-control" value="{{ now()->toDateString() }}">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Indirizzo di consegna</label>
                            <select name="shipping_address_id" class="form-select" required>
                                <option value="">-- Seleziona indirizzo --</option>
                                @foreach(($shippingAddresses ?? collect()) as $addr)
                                    @php
                                        $street = trim(($addr->street ?? '') . (empty($addr->street_number) ? '' : ' ' . $addr->street_number));
                                        $cityLine = trim(($addr->zip_code ?? '') . ' ' . ($addr->city ?? ''));
                                        if (!empty($addr->province)) {
                                            $cityLine = trim($cityLine . ' (' . strtoupper((string) $addr->province) . ')');
                                        }
                                        $parts = array_values(array_filter([
                                            $addr->recipient_name ? (string) $addr->recipient_name : null,
                                            $street,
                                            $addr->additional_info ? (string) $addr->additional_info : null,
                                            $cityLine,
                                            (!empty($addr->country_code) && strtoupper((string) $addr->country_code) !== 'IT') ? strtoupper((string) $addr->country_code) : null,
                                        ], fn ($v) => $v !== null && trim((string) $v) !== ''));
                                        $label = implode(' — ', $parts);
                                        if (!empty($addr->is_default)) {
                                            $label .= ' (predefinito)';
                                        }
                                        $selected = (string) old('shipping_address_id', $invoice->shipping_address_id ?? '') === (string) $addr->address_id;
                                    @endphp
                                    <option value="{{ $addr->address_id }}" {{ $selected ? 'selected' : '' }}>{{ $label ?: ('Indirizzo #'.$addr->address_id) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Note (opzionale)</label>
                            <textarea name="notes" class="form-control" rows="2"></textarea>
                        </div>
                    </div>

                    <div class="table-responsive mt-3">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Prodotto</th>
                                    <th>Quantità</th>
                                    <th>Spedita</th>
                                    <th>Residua</th>
                                    <th style="max-width:160px;">Da spedire</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($invoice->items as $item)
                                    @php
                                        $shipped = round((float) (($shippedByInvoiceItemId[$item->id] ?? 0)), 3);
                                        $remaining = max(0, round((float) $item->quantity - $shipped, 3));
                                    @endphp
                                    <tr>
                                        <td>{{ optional($item->product)->name }}</td>
                                        <td>{{ $item->quantity }}</td>
                                        <td>{{ $shipped }}</td>
                                        <td>{{ $remaining }}</td>
                                        <td style="max-width:160px;">
                                            <input type="number" min="0" step="0.001" max="{{ $remaining }}" name="ship[{{ $item->id }}]" class="form-control form-control-sm" value="{{ $remaining }}">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <button type="submit" class="btn btn-primary">Crea DDT</button>
                </div>
            </form>
        @else
            <div class="alert alert-info">Nessuna quantità residua da spedire: non è possibile creare un nuovo DDT da questa fattura.</div>
        @endif
    @endif

    <a href="{{ route('invoices.edit', $invoice) }}" class="btn btn-warning mt-3">Modifica Fattura</a>
    <a href="{{ route('invoices.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
    <a href="{{ route('invoices.pdf', $invoice) }}" target="_blank" rel="noopener" class="btn btn-primary mt-3">Stampa PDF</a>
    <form action="{{ route('invoices.send_pdf_email', $invoice) }}" method="POST" class="d-inline" onsubmit="return confirm('Inviare il PDF della fattura al cliente via email?')">
        @csrf
        <button type="submit" class="btn btn-outline-primary mt-3">Invia PDF via email</button>
    </form>
    <a href="{{ route('invoices.credit-notes.create', $invoice) }}" class="btn btn-outline-primary mt-3">Crea Nota di Credito</a>
</div>

@endsection
