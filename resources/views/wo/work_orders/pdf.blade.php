<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>WorkOrder PDF</title>
    <style>
        @page { margin: 145px 25px 70px 25px; }

        body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 11px; color: #243240; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; table-layout: fixed; }
        th, td { border: 1px solid #d9e0e7; padding: 6px; text-align: left; vertical-align: top; }
        th { background: #f3f6f8; font-weight: 700; }
        .right { text-align: right; }
        .muted { color: #5f6b76; }
        .small { font-size: 10px; }
        .title { font-size: 18px; font-weight: 700; color: #17212b; }
        .subtitle { font-size: 12px; font-weight: 700; margin-bottom: 4px; }
        .chip { display: inline-block; padding: 3px 8px; border: 1px solid #c9d3dc; border-radius: 999px; font-size: 10px; margin-right: 6px; }
        .section { margin-bottom: 14px; }
        .box-table td { border: none; padding: 0; vertical-align: top; }
        .box { border: 1px solid #d9e0e7; padding: 10px; min-height: 78px; }
        .page-header { position: fixed; top: -110px; left: 0; right: 0; }
        .page-footer { position: fixed; bottom: -45px; left: 0; right: 0; }
        .header-layout td { border: none; padding: 0; vertical-align: top; }
        .company-layout td { border: none; padding: 0; vertical-align: top; }
        .company-logo-cell { width: 110px; padding-right: 4px; }
        .company-logo-cell img { display: block; height: 80px; max-width: 100%; width: auto; }
        .company-name { font-size: 16px; font-weight: 700; }
        .doc-meta { text-align: right; }
        .doc-meta .row { margin-top: 2px; }
        .note { white-space: pre-line; }
        .signature-box { border: 1px solid #d9e0e7; padding: 10px; text-align: center; }
        .signature-box img { max-width: 100%; max-height: 110px; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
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
                $path = 'company-logos/' . basename($p);
                $disk = \Illuminate\Support\Facades\Storage::disk('public');
                if ($disk->exists($path)) {
                    $logoSrc = $disk->path($path);
                }
            }
        }

        $signatureSrc = null;
        if (!empty($workOrder->signature?->signature_path)) {
            $signatureRelativePath = ltrim((string) $workOrder->signature->signature_path, '/');
            if (\Illuminate\Support\Facades\Storage::disk('signatures')->exists($signatureRelativePath)) {
                $signatureSrc = \Illuminate\Support\Facades\Storage::disk('signatures')->path($signatureRelativePath);
            }
        }

        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;
        $isTicket = $workOrder->workOrderable instanceof \App\Models\Ticket;
        $customer = $workOrder->workOrderable?->customer;

        $customerAddress = null;
        if ($customer) {
            $addresses = $customer->addresses;
            $addr = $addresses->firstWhere('is_default', true)
                ?? $addresses->first(fn($a) => $a->hasAddressType(\App\Models\Address::TYPE_BILLING))
                ?? $addresses->first(fn($a) => $a->hasAddressType(\App\Models\Address::TYPE_LEGAL))
                ?? $addresses->first();

            if ($addr) {
                $addrStreet = trim(($addr->street ?? '') . (empty($addr->street_number) ? '' : ' ' . $addr->street_number));
                $addrCity = trim(($addr->zip_code ?? '') . ' ' . ($addr->city ?? ''));
                if (!empty($addr->province)) {
                    $addrCity = trim($addrCity . ' (' . strtoupper((string) $addr->province) . ')');
                }
                $customerAddress = implode(', ', array_filter([$addrStreet, $addrCity], fn($v) => trim((string) $v) !== ''));
            } elseif (!empty($customer->address)) {
                $customerAddress = $customer->address;
            }
        }
    @endphp

    <div class="page-header">
        <table class="header-layout">
            <tr>
                <td style="width: 68%;">
                    <table class="company-layout">
                        <tr>
                            @if($logoSrc)
                                <td class="company-logo-cell">
                                    <img src="{{ $logoSrc }}" alt="Logo Azienda">
                                </td>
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
                                    @if((!empty($company['phone']) || !empty($company['email'])) && !empty($company['website'])) - @endif
                                    @if(!empty($company['website'])){{ $company['website'] }}@endif
                                </div>
                            </td>
                        </tr>
                    </table>
                </td>
                <td style="width: 32%;" class="doc-meta">
                    <div class="title">WorkOrder</div>
                    <div class="row"><strong>Ticket ID:</strong> #{{ $workOrder->id }}</div>
                    <div class="row"><strong>Data:</strong> {{ $workOrder->created_at->format('d/m/Y H:i') }}</div>
                    <div class="row"><strong>Stato:</strong> {{ $workOrder->status_label }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="page-footer small muted">
        Documento generato il {{ now()->format('d/m/Y H:i') }} - Operatore {{ $worker->name ?: ('#' . $worker->id) }}
    </div>
<!--
    <div class="section">
        <span class="chip">{{ $workOrder->context_type_label }}</span>
        <span class="chip">{{ $workOrder->status_label }}</span>
        @if($workOrder->scheduled_at)
            <span class="chip">Pianificata {{ $workOrder->scheduled_at->format('d/m/Y H:i') }}</span>
        @endif
    </div>

    -->

    <table class="box-table">
        <tr>
            <td style="width: 50%; padding-right: 6px;">
                <div class="box">
                    <div class="subtitle">Cliente</div>
                    <div><strong>{{ $workOrder->context_customer_name ?: 'Cliente non specificato' }}</strong></div>
                    @if($customer)
                        <div class="small muted" style="margin-top: 4px;">
                            @if(!empty($customer->customer_code))Codice {{ $customer->customer_code }}@endif
                            @if(!empty($customer->customer_code) && !empty($customer->vat_number)) - @endif
                            @if(!empty($customer->vat_number))P.IVA {{ $customer->vat_number }}@endif
                            @if((!empty($customer->customer_code) || !empty($customer->vat_number)) && !empty($customer->tax_code)) - @endif
                            @if(!empty($customer->tax_code))CF {{ $customer->tax_code }}@endif
                        </div>
                        @if(!empty($customerAddress))
                            <div class="small muted" style="margin-top: 2px;">{{ $customerAddress }}</div>
                        @endif
                        <div class="small muted" style="margin-top: 2px;">
                            @if(!empty($customer->phone)){{ $customer->phone }}@endif
                            @if(!empty($customer->phone) && !empty($customer->email)) - @endif
                            @if(!empty($customer->email)){{ $customer->email }}@endif
                        </div>
                        @if(!empty($customer->pec))
                            <div class="small muted" style="margin-top: 2px;">PEC {{ $customer->pec }}</div>
                        @endif
                    @endif

                </div>
            </td>
            <td style="width: 50%; padding-left: 6px;">
                <div class="box">
                    <div class="subtitle">Timeline</div>
                    <div><strong>Ore totali:</strong> {{ sprintf('%d:%02d', $hours, $minutes) }}</div>
                    @if($workOrder->context_title)
                        <div style="margin-top: 4px;"><strong>Titolo:</strong> {{ $workOrder->context_title }}</div>
                    @endif
                    <div style="margin-top: 4px;"><strong>Team:</strong> {{ optional($workOrder->team)->name ?: '-' }}</div>
                    <div style="margin-top: 4px;"><strong>Operatore:</strong> {{ $worker->name ?: '-' }}</div>     </div>
            </td>
        </tr>
    </table>

    <div class="section">
        <table>
            <tr>
                <th style="width: 50%;">Descrizione lavoro</th>
                <th style="width: 50%;">Note cliente</th>
            </tr>
            <tr>
                <td class="note">{{ $workOrder->job_description ?: 'Nessuna descrizione disponibile.' }}</td>
                <td class="note">{{ $workOrder->customer_notes ?: 'Nessuna nota cliente.' }}</td>
            </tr>
        </table>
    </div>

    @if(!empty($workOrder->internal_notes))
        <div class="section">
            <table>
                <tr>
                    <th>Note interne</th>
                </tr>
                <tr>
                    <td class="note">{{ $workOrder->internal_notes }}</td>
                </tr>
            </table>
        </div>
    @endif

    <div class="section">
        <div class="subtitle">Registrazioni ore</div>
        <table>
            <thead>
                <tr>
                    <th style="width: 18%;">Operatore</th>
                    <th style="width: 18%;">Inizio</th>
                    <th style="width: 18%;">Fine</th>
                    <th style="width: 10%;" class="right">Min</th>
                    <th style="width: 36%;">Nota</th>
                </tr>
            </thead>
            <tbody>
                @forelse($workOrder->timeEntries as $entry)
                    <tr>
                        <td>{{ $entry->worker?->name ?: 'Backoffice / import' }}</td>
                        <td>{{ $entry->started_at ? $entry->started_at->format('d/m/Y H:i') : '-' }}</td>
                        <td>{{ $entry->ended_at ? $entry->ended_at->format('d/m/Y H:i') : '-' }}</td>
                        <td class="right">{{ $entry->minutes ?? '-' }}</td>
                        {{-- @if($isTicket)
                            <td class="right">{{ $entry->extra_minutes ?? 0 }}</td>
                            <td class="right">{{ $entry->deferred_minutes ?? 0 }}</td>
                        @endif --}}
                        <td class="note">{{ $entry->note ?: '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $isTicket ? 7 : 5 }}" class="muted">Nessuna registrazione disponibile.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="section">
        <table class="box-table">
            <tr>
                <td style="width: 52%; padding-right: 6px;">
                    <div class="box">
                        <div class="subtitle">Riepilogo firma cliente</div>
                        <div><strong>Firma:</strong> {{ $workOrder->signature ? 'Presente' : 'Assente' }}</div>
                        <div style="margin-top: 4px;"><strong>Firmato da:</strong> {{ $workOrder->signature?->signed_by_name ?: '-' }}</div>
                        <div style="margin-top: 4px;"><strong>Data firma:</strong> {{ $workOrder->signature?->created_at ? $workOrder->signature->created_at->format('d/m/Y H:i') : '-' }}</div>
                    </div>
                </td>
                <td style="width: 48%; padding-left: 6px;">
                    <div class="signature-box">
                        @if($signatureSrc)
                            <img src="{{ $signatureSrc }}" alt="Firma cliente">
                        @else
                            <div class="muted">Nessuna firma disponibile.</div>
                        @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
