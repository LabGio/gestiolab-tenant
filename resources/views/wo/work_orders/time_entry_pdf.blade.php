<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registrazione WorkOrder PDF</title>
    <style>
        @page { margin: 145px 25px 70px 25px; }

        body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 11px; color: #243240; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; table-layout: fixed; }
        th, td { border: 1px solid #d9e0e7; padding: 7px; text-align: left; vertical-align: top; }
        th { background: #f3f6f8; font-weight: 700; }
        .small { font-size: 10px; }
        .muted { color: #5f6b76; }
        .title { font-size: 18px; font-weight: 700; color: #17212b; }
        .subtitle { font-size: 12px; font-weight: 700; margin-bottom: 4px; }
        .page-header { position: fixed; top: -110px; left: 0; right: 0; }
        .page-footer { position: fixed; bottom: -45px; left: 0; right: 0; }
        .header-layout td, .company-layout td, .box-table td { border: none; padding: 0; vertical-align: top; }
        .company-logo-cell { width: 85px; padding-right: 10px; }
        .company-logo-cell img { max-height: 60px; }
        .company-name { font-size: 16px; font-weight: 700; }
        .doc-meta { text-align: right; }
        .doc-meta .row { margin-top: 2px; }
        .box { border: 1px solid #d9e0e7; padding: 10px; min-height: 90px; }
        .note { white-space: pre-line; }
        .signature-box { border: 1px solid #d9e0e7; padding: 10px; text-align: center; }
        .signature-box img { max-width: 100%; max-height: 110px; }
    </style>
</head>
<body>
    @php
        $company = $companyData ?? [];
        $logoSrc = null;
        if (!empty($company['logo_path'])) {
            $p = $company['logo_path'];
            if (preg_match('/^https?:\/\//', $p)) {
                $logoSrc = $p;
            } else {
                $rel = ltrim($p, '/');
                $logoSrc = strpos($rel, 'storage/') === 0 ? public_path($rel) : public_path('storage/' . $rel);
            }
        }

        $signatureSrc = null;
        if (!empty($workOrder->signature?->signature_path)) {
            $signatureRel = ltrim((string) $workOrder->signature->signature_path, '/');
            $signatureSrc = strpos($signatureRel, 'storage/') === 0
                ? public_path($signatureRel)
                : public_path('storage/' . $signatureRel);
        }

        $entryHours = intdiv((int) ($timeEntry->minutes ?? 0), 60);
        $entryMinutes = (int) ($timeEntry->minutes ?? 0) % 60;
        $customer = $workOrder->workOrderable?->customer;
        $isTicket = $workOrder->workOrderable instanceof \App\Models\Ticket;
    @endphp

    <div class="page-header">
        <table class="header-layout">
            <tr>
                <td style="width: 68%;">
                    <table class="company-layout">
                        <tr>
                            @if($logoSrc)
                                <td class="company-logo-cell"><img src="{{ $logoSrc }}" alt="Logo Azienda"></td>
                            @endif
                            <td>
                                <div class="company-name">{{ $company['name'] ?? 'La tua Azienda' }}</div>
                                <div class="small muted">
                                    @if(!empty($company['address']) || !empty($company['tax_info']))
                                        {{ str_replace(["\r\n", "\n", "\r"], ' ', $company['address'] ?? '') }}@if(!empty($company['address']) && !empty($company['tax_info'])) - @endif{{ $company['tax_info'] ?? '' }}
                                    @endif
                                </div>
                                <div class="small muted">
                                    @if(!empty($company['phone'])){{ $company['phone'] }}@endif
                                    @if(!empty($company['phone']) && !empty($company['email'])) - @endif
                                    @if(!empty($company['email'])){{ $company['email'] }}@endif
                                </div>
                            </td>
                        </tr>
                    </table>
                </td>
                <td style="width: 32%;" class="doc-meta">
                    <div class="title">Registrazione ore</div>
                    <div class="row"><strong>ID registrazione:</strong> #{{ $timeEntry->id }}</div>
                    <div class="row"><strong>WorkOrder:</strong> #{{ $workOrder->id }}</div>
                    <div class="row"><strong>Riferimento:</strong> {{ $workOrder->context_reference }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="page-footer small muted">
        Documento generato il {{ now()->format('d/m/Y H:i') }} - Operatore {{ $worker->name ?: ('#' . $worker->id) }}
    </div>

    <table class="box-table">
        <tr>
            <td style="width: 50%; padding-right: 6px;">
                <div class="box">
                    <div class="subtitle">Contesto</div>
                    <div><strong>{{ $workOrder->context_type_label }}</strong> - {{ $workOrder->context_reference }}</div>
                    <div style="margin-top: 4px;"><strong>Cliente:</strong> {{ $workOrder->context_customer_name ?: 'Cliente non specificato' }}</div>
                    @if($workOrder->context_title)
                        <div style="margin-top: 4px;"><strong>Titolo:</strong> {{ $workOrder->context_title }}</div>
                    @endif
                    <div style="margin-top: 4px;"><strong>Stato WorkOrder:</strong> {{ $workOrder->status_label }}</div>
                    @if($customer && !empty($customer->vat_number))
                        <div class="small muted" style="margin-top: 4px;">P.IVA {{ $customer->vat_number }}</div>
                    @endif
                </div>
            </td>
            <td style="width: 50%; padding-left: 6px;">
                <div class="box">
                    <div class="subtitle">Dettaglio registrazione</div>
                    <div><strong>Operatore:</strong> {{ $timeEntry->worker?->name ?: ($worker->name ?: '-') }}</div>
                    <div style="margin-top: 4px;"><strong>Inizio:</strong> {{ $timeEntry->started_at ? $timeEntry->started_at->format('d/m/Y H:i') : '-' }}</div>
                    <div style="margin-top: 4px;"><strong>Fine:</strong> {{ $timeEntry->ended_at ? $timeEntry->ended_at->format('d/m/Y H:i') : '-' }}</div>
                    <div style="margin-top: 4px;"><strong>Durata:</strong> {{ sprintf('%d:%02d', $entryHours, $entryMinutes) }} ({{ $timeEntry->minutes ?? 0 }} min)</div>
                    @if($isTicket)
                        <div style="margin-top: 4px;"><strong>Extra:</strong> {{ $timeEntry->extra_minutes ?? 0 }} min</div>
                        <div style="margin-top: 4px;"><strong>Differiti:</strong> {{ $timeEntry->deferred_minutes ?? 0 }} min</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <table>
        <tr>
            <th style="width: 60%;">Nota registrazione</th>
            <th style="width: 40%;">Descrizione lavoro</th>
        </tr>
        <tr>
            <td class="note">{{ $timeEntry->note ?: 'Nessuna nota inserita.' }}</td>
            <td class="note">{{ $workOrder->job_description ?: 'Nessuna descrizione disponibile.' }}</td>
        </tr>
    </table>

    <table class="box-table">
        <tr>
            <td style="width: 52%; padding-right: 6px;">
                <div class="box">
                    <div class="subtitle">Firma cliente</div>
                    <div><strong>Firma:</strong> {{ $workOrder->signature ? 'Presente' : 'Assente' }}</div>
                    <div style="margin-top: 4px;"><strong>Firmato da:</strong> {{ $workOrder->signature?->signed_by_name ?: '-' }}</div>
                    <div style="margin-top: 4px;"><strong>Data firma:</strong> {{ $workOrder->signature?->created_at ? $workOrder->signature->created_at->format('d/m/Y H:i') : '-' }}</div>
                </div>
            </td>
            <td style="width: 48%; padding-left: 6px;">
                <div class="signature-box">
                    @if($signatureSrc && file_exists($signatureSrc))
                        <img src="{{ $signatureSrc }}" alt="Firma cliente">
                    @else
                        <div class="muted">Nessuna firma disponibile.</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
