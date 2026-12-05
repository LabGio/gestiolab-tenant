<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DDT PDF</title>
    <style>
        @page { margin: 170px 25px 180px 25px; }

        body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 12px; color: #333; }
        .header { text-align: left; margin-bottom: 8px; }
        .company { font-size: 16px; font-weight: 700; }
        .meta { margin-bottom: 10px; }
        .logo { margin-bottom: 10px; }
        .logo img { display: block; height: 80px; max-width: 100%; width: auto; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; table-layout: fixed; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; vertical-align: top; }
        .right { text-align: right; }
        .total-row td { border-top: 2px solid #333; font-weight: 700; }

        .header-layout { width: 100%; border-collapse: collapse; margin: 0 0 8px 0; table-layout: fixed; }
        .header-layout td { border: none; padding: 0; vertical-align: top; }
        .company-layout { width: 100%; border-collapse: collapse; margin: 0; table-layout: fixed; }
        .company-layout td { border: none; padding: 0; vertical-align: top; }
        .company-logo-cell { width: 110px; padding-right: 4px; }
        .company-logo-cell .logo { margin-bottom: 0; }
        .company-details { padding-top: 2px; font-size: 11px; line-height: 1.25; }
        .doc-meta { text-align: right; }
        .doc-meta .title { font-size: 14px; font-weight: 700; margin-bottom: 4px; }
        .doc-meta .row { margin-top: 2px; }

        .boxes { width: 100%; border-collapse: collapse; margin: 0; table-layout: fixed; }
        .boxes td { border: none; padding: 0; vertical-align: top; }
        .box { width: 100%; border-collapse: collapse; margin: 0; table-layout: fixed; }
        .box th, .box td { border: 1px solid #ddd; padding: 6px; vertical-align: top; }
        .box th { background: #f5f5f5; font-weight: 700; }
        .muted { font-size: 10px; color: #555; }

        .meta-table { width: 100%; border-collapse: collapse; margin: 0; table-layout: fixed; }
        .meta-table td { border: none; padding: 0; }

        .product-name { font-weight: 700; }
        .product-meta { font-size: 10px; color: #555; margin-top: 2px; }
        .product-desc { font-size: 10px; color: #555; margin-top: 3px; word-wrap: break-word; }

        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }

        .page-header { position: fixed; top: -115px; left: 0; right: 0; }
        .page-footer { position: fixed; bottom: -90px; left: 0; right: 0; }
        .signatures-footer { position: fixed; left: 0; right: 0; bottom: -150px; }
        .signatures-footer .muted { margin-top: 4px; text-align: right; }
    </style>
</head>
<body>
    @if(!$ddt->ddt_number)
        <div style="text-align: center; font-size: 20px; font-weight: bold;">BOZZA - NON CONFERMATO</div>
    @endif
    @php
        $company = $companyData ?? [];
        $logoSrc = null;
        if (!empty($company['logo_path'])) {
            $path = \App\Services\TenantCompanyLogo::diskPath($company['logo_path']);
            if ($path) {
                $disk = \Illuminate\Support\Facades\Storage::disk('public');
                if ($disk->exists($path)) {
                    $logoSrc = $disk->path($path);
                }
            }
        }
    @endphp
    @php
        // Totali rimossi dal footer su richiesta.
    @endphp

    <div class="page-header">
        <table class="header-layout">
            <tr>
                <td style="width: 68%;">
                    <div class="header">
                        <table class="company-layout">
                            <tr>
                                @if($logoSrc)
                                    <td class="company-logo-cell">
                                        <div class="logo">
                                            <img src="{{ $logoSrc }}" alt="Logo Azienda">
                                        </div>
                                    </td>
                                @endif
                                <td class="company-details">
                                    <div class="company">{{ $company['name'] ?? 'La tua Azienda' }}</div>
                                    <div>
                                        @if(!empty($company['address']) || !empty($company['tax_info']))
                                            {{ str_replace(["\r\n","\n","\r"], ' ', $company['address'] ?? '') }}@if(!empty($company['address']) && !empty($company['tax_info'])) — @endif{{ $company['tax_info'] ?? '' }}
                                        @else
                                            Via Esempio 1 — CAP Città — P.IVA 0000000000
                                        @endif
                                    </div>
                                    @if(!empty($company['rea_info']) || !empty($company['phone']) || !empty($company['email']) || !empty($company['website']))
                                    <div>
                                        @if(!empty($company['rea_info'])){{ $company['rea_info'] }}@endif
                                        @if(!empty($company['rea_info']) && (!empty($company['phone']) || !empty($company['email']) || !empty($company['website']))) — @endif
                                        @if(!empty($company['phone']))Tel: {{ $company['phone'] }}@endif
                                        @if(!empty($company['phone']) && (!empty($company['email']) || !empty($company['website']))) — @endif
                                        @if(!empty($company['email'])){{ $company['email'] }}@endif
                                        @if(!empty($company['email']) && !empty($company['website'])) — @endif
                                        @if(!empty($company['website'])){{ $company['website'] }}@endif
                                    </div>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </div>
                </td>
                <td style="width: 32%;" class="doc-meta">
                    <div class="title">DDT</div>
                    <div class="row"><strong>Numero:</strong> {{ $ddt->ddt_number ?: 'Non assegnato' }}</div>
                    <div class="row"><strong>Data:</strong> {{ $ddt->ddt_date ? $ddt->ddt_date->format('d/m/Y') : '' }}</div>
                </td>
            </tr>
        </table>
    </div>

    @php
        $ship = $ddt->shippingAddress ?? null;
        $shipRecipient = $ship && !empty($ship->recipient_name) ? trim((string) $ship->recipient_name) : null;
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

        $cust = $ddt->customer ?? null;
        $custAddr = null;
        if ($cust) {
            $addrs = $cust->relationLoaded('addresses') ? $cust->addresses : $cust->addresses()->get();
            $custAddr = $addrs->first(fn($a) => (bool) $a->is_default && $a->hasAddressType('BILLING'))
                ?? $addrs->first(fn($a) => (bool) $a->is_default)
                ?? $addrs->first(fn($a) => $a->hasAddressType('BILLING'))
                ?? $addrs->first(fn($a) => $a->hasAddressType('LEGAL'))
                ?? $addrs->first();
        }

        $custStreet = $custAddr ? trim(($custAddr->street ?? '') . (empty($custAddr->street_number) ? '' : ' ' . $custAddr->street_number)) : null;
        $custCity = $custAddr ? trim(($custAddr->zip_code ?? '') . ' ' . ($custAddr->city ?? '')) : null;
        if ($custAddr && !empty($custAddr->province)) {
            $custCity = trim(($custCity ?? '') . ' (' . strtoupper((string) $custAddr->province) . ')');
        }
        $custLine = $custAddr ? implode(' — ', array_values(array_filter([
            $custStreet,
            $custAddr->additional_info ? (string) $custAddr->additional_info : null,
            $custCity,
        ], fn($v) => $v !== null && trim((string)$v) !== ''))) : null;

        $custTax = [];
        if (!empty($cust?->vat_number)) { $custTax[] = 'P.IVA ' . $cust->vat_number; }
        if (!empty($cust?->tax_code)) { $custTax[] = 'C.F. ' . $cust->tax_code; }
        $custTaxLine = implode(' — ', $custTax);
    @endphp

    <div class="meta">
        <table class="boxes">
            <tr>
                <td style="width: 50%; padding-right: 6px;">
                    <table class="box">
                        <tr>
                            <th>Dati cliente</th>
                        </tr>
                        <tr>
                            <td>
                                <div><strong>{{ $cust?->company_name ?: '-' }}</strong></div>
                                @if(!empty($custTaxLine))
                                    <div class="muted">{{ $custTaxLine }}</div>
                                @endif
                                <div style="margin-top:4px;">{{ $custLine ?: '-' }}</div>
                            </td>
                        </tr>
                    </table>
                </td>
                <td style="width: 50%; padding-left: 6px;">
                    <table class="box">
                        <tr>
                            <th>Indirizzo di spedizione</th>
                        </tr>
                        <tr>
                            <td>
                                @if(!empty($shipRecipient))
                                    <div><strong>{{ $shipRecipient }}</strong></div>
                                    <div style="margin-top:4px;">{{ $shipLine ?: '-' }}</div>
                                @else
                                    {{ $shipLine ?: '-' }}
                                @endif
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 85%;">Prodotto</th>
                <th style="width: 15%;">Qtà</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ddt->items as $item)
            <tr>
                @php
                    $productName = $item->nameproduct ?: optional($item->product)->name;
                    $barcode = $item->barcode ?: optional($item->product)->barcode;
                    $description = $item->description ?: optional($item->product)->description;
                    $serialNumbers = $item->serials->pluck('serial_number')->filter()->values();
                @endphp
                <td>
                    <div class="product-name">{{ $productName ?: '-' }}</div>
                    @if(!empty($barcode))
                        <div class="product-meta">Barcode: {{ $barcode }}</div>
                    @endif
                    @if($serialNumbers->isNotEmpty())
                        <div class="product-meta">Seriali: {{ $serialNumbers->implode(', ') }}</div>
                    @endif
                    @if(!empty($description))
                        <div class="product-desc">{!! nl2br(e($description)) !!}</div>
                    @endif
                </td>
                <td class="right">{{ $item->quantity }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="box" style="width:100%; margin-top: 8px;">
        <tr>
            <th style="width: 16%;">N. colli</th>
            <th style="width: 22%;">Aspetto beni</th>
            <th style="width: 22%;">Mezzo di trasporto</th>
            <th style="width: 14%;">Porto</th>
            <th style="width: 26%;">Causale</th>
        </tr>
        <tr>
            <td>{{ $ddt->packages_count ?? '-' }}</td>
            <td>{{ $ddt->goods_appearance ?: '-' }}</td>
            <td>{{ $ddt->transportation_method ?: '-' }}</td>
            <td>{{ $ddt->freight_type ?: '-' }}</td>
            <td>{{ $ddt->reason ?: '-' }}</td>
        </tr>
    </table>

    <div>
        <strong>Note:</strong>
        <div style="margin-top:6px;">{{ $ddt->notes ?? '-' }}</div>
    </div>

    @php
        $woSig = optional($ddt->workOrder)->signature;
        $sigSrc = null;
        if ($woSig && !empty($woSig->signature_path)) {
            $sigRelativePath = \App\Services\TenantSignatureStorage::workOrder($ddt->workOrder, (string) $woSig->signature_path);
            if (\Illuminate\Support\Facades\Storage::disk('signatures')->exists($sigRelativePath)) {
                $sigSrc = \Illuminate\Support\Facades\Storage::disk('signatures')->path($sigRelativePath);
            }
        }

        $driverSigSrc = null;
        if (!empty($ddt->driver_signature_path)) {
            $driverSigRelativePath = \App\Services\TenantSignatureStorage::ddt($ddt, 'driver', (string) $ddt->driver_signature_path);
            if (\Illuminate\Support\Facades\Storage::disk('signatures')->exists($driverSigRelativePath)) {
                $driverSigSrc = \Illuminate\Support\Facades\Storage::disk('signatures')->path($driverSigRelativePath);
            }
        }

        $recipientSigSrc = null;
        if (!empty($ddt->recipient_signature_path)) {
            $recipientSigRelativePath = \App\Services\TenantSignatureStorage::ddt($ddt, 'recipient', (string) $ddt->recipient_signature_path);
            if (\Illuminate\Support\Facades\Storage::disk('signatures')->exists($recipientSigRelativePath)) {
                $recipientSigSrc = \Illuminate\Support\Facades\Storage::disk('signatures')->path($recipientSigRelativePath);
            }
        }
    @endphp
    <div class="signatures-footer">
        <table class="boxes">
            <tr>
                <td style="width: 50%; padding-right: 6px;">
                    <table class="box" style="margin:0;">
                        <tr>
                            <th>Firma corriere / conducente</th>
                        </tr>
                        <tr>
                            <td style="height: 95px;">
                                <div><strong>Nominativo:</strong> {{ $ddt->driver_signature ?: '-' }}</div>
                                @if($driverSigSrc && file_exists($driverSigSrc))
                                    <div style="margin-top:8px;">
                                        <img src="{{ $driverSigSrc }}" alt="Firma conducente" style="max-width: 220px; max-height: 60px;">
                                    </div>
                                @else
                                    <div style="margin-top: 44px; border-top: 1px solid #bbb;"></div>
                                @endif
                            </td>
                        </tr>
                    </table>
                </td>
                <td style="width: 50%; padding-left: 6px;">
                    <table class="box" style="margin:0;">
                        <tr>
                            <th>Firma cliente / destinatario</th>
                        </tr>
                        <tr>
                            <td style="height: 95px;">
                                <div><strong>Nominativo:</strong> {{ $ddt->recipient_signature ?: ($woSig->signed_by_name ?? '-') }}</div>
                                @if($recipientSigSrc && file_exists($recipientSigSrc))
                                    <div style="margin-top:8px;">
                                        <img src="{{ $recipientSigSrc }}" alt="Firma destinatario" style="max-width: 220px; max-height: 60px;">
                                    </div>
                                @elseif($woSig && $sigSrc && file_exists($sigSrc))
                                    <div style="margin-top:8px;">
                                        <img src="{{ $sigSrc }}" alt="Firma destinatario" style="max-width: 220px; max-height: 60px;">
                                    </div>
                                @else
                                    <div style="margin-top: 44px; border-top: 1px solid #bbb;"></div>
                                @endif
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
        @if($woSig && $woSig->signed_at)
            <div class="muted">
                Firma cliente registrata il {{ \Carbon\Carbon::parse($woSig->signed_at)->format('d/m/Y H:i') }}
            </div>
        @endif
    </div>

  <script type="text/php">
    if (isset($pdf)) {
        $generatedAt = "{{ now()->format('d/m/Y H:i') }}";
        $leftText = "Documento generato il " . $generatedAt;
        $size = 8;
        $font = $fontMetrics->get_font("DejaVu Sans", "normal");

        // Posiziona la riga molto in basso.
        $y = $pdf->get_height() - 18;

        $marginLeft = 20;
        $marginRight = 20;

        $pdf->page_text($marginLeft, $y, $leftText, $font, $size, [0.45, 0.45, 0.45]);

        $pageCount = method_exists($pdf, 'get_page_count') ? (int) $pdf->get_page_count() : (isset($PAGE_COUNT) ? (int) $PAGE_COUNT : null);

        // Se c'è una sola pagina, non stampare "Pagina 1 di 1".
        // Usiamo i placeholder DomPDF così il numero pagina è corretto su ogni pagina.
        if (!empty($pageCount) && $pageCount > 1) {
            $rightText = "Pagina {PAGE_NUM} di {PAGE_COUNT}";
            $rightTextForWidth = "Pagina " . $pageCount . " di " . $pageCount;
            $rightWidth = $fontMetrics->get_text_width($rightTextForWidth, $font, $size);
            $xRight = $pdf->get_width() - $rightWidth - $marginRight;
            $pdf->page_text($xRight, $y, $rightText, $font, $size, [0.45, 0.45, 0.45]);
        }
    }
</script>

</body>
</html>
