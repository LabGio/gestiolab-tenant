@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-speedometer2 me-2"></i>Dashboard</h1>
        <div class="d-flex align-items-center" style="gap: .5rem;">
            <a href="{{ route('subjects.create', ['role' => 'customer']) }}" class="btn btn-outline-primary">
                <i class="bi bi-person-plus"></i> Nuova anagrafica
            </a>
            <a href="{{ route('orders.create') }}" class="btn btn-outline-primary">
                <i class="bi bi-plus-circle"></i> Nuovo ordine
            </a>
            <a href="{{ route('invoices.create2') }}" class="btn btn-primary">
                <i class="bi bi-upc-scan"></i> Nuova fattura (barcode)
            </a>
            <a href="{{ route('invoices.create') }}" class="btn btn-outline-primary">
                <i class="bi bi-receipt"></i> Nuova fattura
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-6 col-xl-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted">Anagrafiche cliente</div>
                            <div class="fs-3 fw-bold">{{ $stats['customers'] ?? 0 }}</div>
                        </div>
                        <div class="fs-3 text-primary"><i class="bi bi-people"></i></div>
                    </div>
                    <a href="{{ route('subjects.index', ['role' => 'customer']) }}" class="stretched-link"></a>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted">Prodotti</div>
                            <div class="fs-3 fw-bold">{{ $stats['products'] ?? 0 }}</div>
                        </div>
                        <div class="fs-3 text-primary"><i class="bi bi-box-seam"></i></div>
                    </div>
                    <a href="{{ route('products.index') }}" class="stretched-link"></a>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted">Preventivi</div>
                            <div class="fs-3 fw-bold">{{ $stats['quotes'] ?? 0 }}</div>
                            <div class="small text-muted">Questo mese: {{ $stats['orders_month'] ?? 0 }} ordini</div>
                        </div>
                        <div class="fs-3 text-primary"><i class="bi bi-file-earmark-text"></i></div>
                    </div>
                    <a href="{{ route('quotes.index') }}" class="stretched-link"></a>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted">Ordini</div>
                            <div class="fs-3 fw-bold">{{ $stats['orders'] ?? 0 }}</div>
                            <div class="small text-muted">Aperti: {{ $stats['orders_open'] ?? 0 }}</div>
                        </div>
                        <div class="fs-3 text-primary"><i class="bi bi-cart-check"></i></div>
                    </div>
                    <a href="{{ route('orders.index') }}" class="stretched-link"></a>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted">DDT</div>
                            <div class="fs-3 fw-bold">{{ $stats['ddts'] ?? 0 }}</div>
                        </div>
                        <div class="fs-3 text-primary"><i class="bi bi-truck"></i></div>
                    </div>
                    <a href="{{ route('ddts.index') }}" class="stretched-link"></a>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted">Fatture</div>
                            <div class="fs-3 fw-bold">{{ $stats['invoices'] ?? 0 }}</div>
                            <div class="small text-muted">Pagate: {{ $stats['invoices_paid'] ?? 0 }} · Mese: {{ $stats['invoices_month'] ?? 0 }}</div>
                        </div>
                        <div class="fs-3 text-primary"><i class="bi bi-receipt"></i></div>
                    </div>
                    <a href="{{ route('invoices.index') }}" class="stretched-link"></a>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-3">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted">Fatture passive</div>
                            <div class="fs-3 fw-bold">{{ $stats['received_invoices_total'] ?? 0 }}</div>
                            <div class="small text-muted">Da processare: {{ $stats['received_invoices_pending'] ?? 0 }}</div>
                        </div>
                        <div class="fs-3 text-primary"><i class="bi bi-box-arrow-in-down"></i></div>
                    </div>
                    <a href="{{ route('passive-invoices.dashboard') }}" class="stretched-link"></a>
                </div>
            </div>
        </div>
    </div>

    @if(app(\App\Services\TenantFeatures::class)->enabled('agenda') && !empty($agendaSnapshot['summary']))
        <div class="row g-3 mb-3">
            <div class="col-12">
                <div class="card shadow-sm border-0 overflow-hidden">
                    <div class="card-body p-4" style="background: linear-gradient(135deg, rgba(13,110,253,0.08), rgba(255,193,7,0.10));">
                        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 align-items-lg-center mb-3">
                            <div>
                                <div class="text-uppercase small fw-semibold text-muted">Focus agenda</div>
                                <h2 class="h4 mb-1">Impegni urgenti e prossimi</h2>
                                <div class="text-muted">Panoramica rapida degli impegni aperti prima di entrare nei moduli operativi.</div>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <a href="{{ route('agenda-items.index', ['status' => 'open']) }}" class="btn btn-outline-primary">Apri agenda</a>
                                <a href="{{ route('agenda-items.create') }}" class="btn btn-primary">Nuovo impegno</a>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-6 col-md-4 col-xl-2">
                                <div class="bg-white border rounded-3 p-3 h-100">
                                    <div class="small text-muted">Aperti</div>
                                    <div class="fs-4 fw-bold">{{ $agendaSnapshot['summary']['open'] }}</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <div class="bg-white border rounded-3 p-3 h-100">
                                    <div class="small text-muted">Oggi</div>
                                    <div class="fs-4 fw-bold text-warning-emphasis">{{ $agendaSnapshot['summary']['today'] }}</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4 col-xl-2">
                                <div class="bg-white border rounded-3 p-3 h-100">
                                    <div class="small text-muted">Scaduti</div>
                                    <div class="fs-4 fw-bold text-danger-emphasis">{{ $agendaSnapshot['summary']['overdue'] }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            @forelse($agendaSnapshot['items'] as $agendaItem)
                                <div class="col-12 col-xl-6">
                                    <div class="bg-white border rounded-3 p-3 h-100">
                                        <div class="d-flex justify-content-between align-items-start gap-3">
                                            <div>
                                                <div class="small text-muted">{{ $agendaItem->scheduledAtForDisplay() }} · {{ $agendaItem->timeContextLabel() }}</div>
                                                <div class="fw-semibold">{{ $agendaItem->reason }}</div>
                                                <div>{{ $agendaItem->customer_display_name ?: 'Cliente non specificato' }}</div>
                                            </div>
                                            <div class="d-flex flex-column align-items-end gap-1">
                                                <span class="badge {{ $agendaItem->status_badge_class }}">{{ $agendaItem->status_label }}</span>
                                                <span class="badge {{ $agendaItem->urgencyBadgeClass() }}">{{ $agendaItem->urgencyLabel() }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="col-12">
                                    <div class="alert alert-light border mb-0">Nessun impegno urgente nei prossimi 7 giorni.</div>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if(app(\App\Services\TenantFeatures::class)->enabled('accounting'))
        <div class="row g-3 mb-3">
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-calculator me-2"></i>Contabilità di base</span>
                        <div class="d-flex align-items-center" style="gap: .5rem;">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('invoices.index') }}">Fatture</a>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('passive-invoices.index') }}">Fatture passive</a>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('accounting.scadenze.index') }}">Scadenze</a>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12 col-md-6 col-xl-3">
                                <div class="border rounded p-3 h-100">
                                    <div class="text-muted">Fatture emesse (mese)</div>
                                    <div class="fs-4 fw-bold">€ {{ number_format((float) ($accounting['mtd']['revenue'] ?? 0), 2, ',', '.') }}</div>
                                    <div class="small text-muted">Per data documento, escluse le bozze</div>
                                </div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <div class="border rounded p-3 h-100">
                                    <div class="text-muted">Incassato (mese)</div>
                                    <div class="fs-4 fw-bold">€ {{ number_format((float) ($accounting['mtd']['cash_in'] ?? 0), 2, ',', '.') }}</div>
                                    <div class="small text-muted">Pagamenti registrati nel mese</div>
                                </div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <div class="border rounded p-3 h-100">
                                    <div class="text-muted">Scadenze clienti aperte</div>
                                    <div class="fs-4 fw-bold">€ {{ number_format((float) ($accounting['open']['receivables'] ?? 0), 2, ',', '.') }}</div>
                                    <div class="small text-muted">
                                        Scadute: € {{ number_format((float) ($accounting['open']['overdue_receivables'] ?? 0), 2, ',', '.') }}
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 col-md-6 col-xl-3">
                                <div class="border rounded p-3 h-100">
                                    <div class="text-muted">Fatture passive (mese)</div>
                                    <div class="fs-4 fw-bold">€ {{ number_format((float) ($accounting['mtd']['expenses'] ?? 0), 2, ',', '.') }}</div>
                                    <div class="small text-muted">Pagamenti fornitori mese: € {{ number_format((float) ($accounting['mtd']['cash_out'] ?? 0), 2, ',', '.') }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center mt-3" style="gap: .75rem;">
                            <div class="small text-muted">
                                Anno — fatture emesse: <strong>€ {{ number_format((float) ($accounting['ytd']['revenue'] ?? 0), 2, ',', '.') }}</strong>
                                · incassi registrati: <strong>€ {{ number_format((float) ($accounting['ytd']['cash_in'] ?? 0), 2, ',', '.') }}</strong>
                                · pagamenti fornitori: <strong>€ {{ number_format((float) ($accounting['ytd']['cash_out'] ?? 0), 2, ',', '.') }}</strong>
                            </div>
                            <div class="small">
                                <a href="{{ route('accounting.scadenze.index', ['type' => 'customer', 'status' => 'open']) }}">Scadenze clienti</a>
                                ·
                                <a href="{{ route('accounting.scadenze.index', ['type' => 'supplier', 'status' => 'open']) }}">Scadenze fornitori</a>
                                ·
                                <a href="{{ route('invoices.index', ['search' => 'Bozza']) }}">Vedi bozze</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-cart-check me-2"></i>Ultimi ordini</span>
                    <a href="{{ route('orders.index') }}" class="btn btn-sm btn-outline-secondary">Vedi tutti</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0" style="table-layout: fixed;">
                            <thead>
                                <tr>
                                    <th style="width: 140px;">Numero</th>
                                    <th>Cliente</th>
                                    <th style="width: 120px;">Data</th>
                                    <th style="width: 120px;" class="text-end">Totale</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentOrders as $order)
                                    <tr>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <a href="{{ route('orders.show', $order) }}">{{ $order->order_number }}</a>
                                        </td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($order->customer)->company_name }}</td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $order->order_date ? $order->order_date->format('d/m/Y') : '' }}</td>
                                        <td class="text-end" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">€ {{ number_format((float) $order->total, 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted p-3">Nessun ordine disponibile.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-receipt me-2"></i>Ultime fatture</span>
                    <a href="{{ route('invoices.index') }}" class="btn btn-sm btn-outline-secondary">Vedi tutte</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0" style="table-layout: fixed;">
                            <thead>
                                <tr>
                                    <th style="width: 160px;">Numero</th>
                                    <th>Cliente</th>
                                    <th style="width: 120px;">Data</th>
                                    <th style="width: 120px;" class="text-end">Totale</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentInvoices as $invoice)
                                    <tr>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a>
                                        </td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($invoice->customer)->company_name }}</td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $invoice->invoice_date ? $invoice->invoice_date->format('d/m/Y') : '' }}</td>
                                        <td class="text-end" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">€ {{ number_format((float) $invoice->total, 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted p-3">Nessuna fattura disponibile.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-file-earmark-text me-2"></i>Ultimi preventivi</span>
                    <a href="{{ route('quotes.index') }}" class="btn btn-sm btn-outline-secondary">Vedi tutti</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0" style="table-layout: fixed;">
                            <thead>
                                <tr>
                                    <th style="width: 160px;">Numero</th>
                                    <th>Cliente</th>
                                    <th style="width: 120px;">Data</th>
                                    <th style="width: 120px;" class="text-end">Totale</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentQuotes as $quote)
                                    <tr>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <a href="{{ route('quotes.show', $quote) }}">{{ $quote->quote_number }}</a>
                                        </td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($quote->customer)->company_name }}</td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $quote->quote_date ? $quote->quote_date->format('d/m/Y') : '' }}</td>
                                        <td class="text-end" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">€ {{ number_format((float) $quote->total, 2, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted p-3">Nessun preventivo disponibile.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>
                        <i class="bi bi-bell me-2"></i>Notifiche FatturaPA
                        @if(($stats['fatturapa_pending_notifications'] ?? 0) > 0)
                            <span class="badge text-bg-warning ms-2">{{ $stats['fatturapa_pending_notifications'] }}</span>
                        @endif
                    </span>
                    <a href="{{ route('notifications.index') }}" class="btn btn-sm btn-outline-secondary">Apri</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0" style="table-layout: fixed;">
                            <thead>
                                <tr>
                                    <th>Tipo</th>
                                    <th style="width: 160px;">Fattura</th>
                                    <th style="width: 160px;">Ricevuta</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($pendingNotifications as $n)
                                    <tr>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $n->notification_type }}</td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($n->invoice)->invoice_number }}</td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $n->received_at ? $n->received_at->format('d/m/Y H:i') : '' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-muted p-3">Nessuna notifica in attesa.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer small text-muted">
                    Fatture ricevute da processare: {{ $stats['received_invoices_pending'] ?? 0 }} · <a href="{{ route('passive-invoices.dashboard') }}">Dashboard passiva</a>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-box-arrow-in-down me-2"></i>Ultime fatture passive ricevute</span>
                    <a href="{{ route('passive-invoices.index') }}" class="btn btn-sm btn-outline-secondary">Vedi tutte</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0" style="table-layout: fixed;">
                            <thead>
                                <tr>
                                    <th style="width: 160px;">Numero</th>
                                    <th>Fornitore</th>
                                    <th style="width: 120px;">Data</th>
                                    <th style="width: 120px;" class="text-end">Totale</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentReceivedInvoices as $ri)
                                    <tr>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <a href="{{ route('passive-invoices.show', $ri) }}">{{ $ri->invoice_number ?: ('ID ' . $ri->id) }}</a>
                                            <div class="small text-muted">{{ strtoupper($ri->status ?? '') }}</div>
                                        </td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            {{ $ri->supplier_name ?: 'N/D' }}
                                        </td>
                                        <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            {{ $ri->invoice_date ? $ri->invoice_date->format('d/m/Y') : ($ri->received_at?->format('d/m/Y') ?? '') }}
                                        </td>
                                        <td class="text-end" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            € {{ number_format((float) $ri->total, 2, ',', '.') }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted p-3">Nessuna fattura passiva disponibile.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
