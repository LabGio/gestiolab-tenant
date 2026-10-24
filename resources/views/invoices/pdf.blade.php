<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fattura PDF</title>
    <style>
        @page { margin: 170px 25px 125px 25px; }

        body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 12px; color: #333; }
        .header { text-align: left; margin-bottom: 8px; }
        .company { font-size: 16px; font-weight: 700; }
        .meta { margin-bottom: 10px; }
        .logo { margin-bottom: 10px; }
        .logo img { display: block; height: 80px; max-width: 100%; width: auto; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; table-layout: fixed; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; vertical-align: top; }
        th { background: #f5f5f5; }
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

        .footer-line { border-top: 1px solid #ddd; margin-top: 6px; padding-top: 6px; }
        .footer-totals { width: 100%; border-collapse: collapse; margin: 0; }
        .footer-totals td { border: none; padding: 1px 0; }
        .footer-totals .label { text-align: right; padding-right: 10px; font-weight: 700; }
        .footer-totals .value { text-align: right; white-space: nowrap; }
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
    @endphp
    @php
        $totalWithVat = $invoice->items->sum(function($it){
            return ($it->subtotal ?? 0) * (1 + (($it->vat_rate ?? 22.00) / 100));
        });
        $totalVat = $invoice->items->sum(function($it){
            return ($it->subtotal ?? 0) * (($it->vat_rate ?? 22.00) / 100);
        });
        $advanceCompensation = !$invoice->isAdvance() ? (float) $invoice->advanceInvoices->sum(function($advance) {
            return (float) ($advance->pivot->amount_used ?? ($advance->advance_amount ?? $advance->total ?? 0));
        }) : 0;
        $totalWithVat = max(0, $totalWithVat - $advanceCompensation);
        $statusLabels = [
            'draft' => 'Bozza',
            'sent' => 'Inviata',
            'partially_paid' => 'Parzialmente pagata',
            'paid' => 'Pagata',
        ];
        $statusLabel = $statusLabels[$invoice->status] ?? $invoice->status;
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
                                    @if(!empty($company['name']))
                                        <div class="company">{{ $company['name'] }}</div>
                                    @endif
                                    @if(!empty($company['address']) || !empty($company['tax_info']))
                                        <div>
                                            {{ str_replace(["\r\n","\n","\r"], ' ', $company['address'] ?? '') }}@if(!empty($company['address']) && !empty($company['tax_info'])) — @endif{{ $company['tax_info'] ?? '' }}
                                        </div>
                                    @endif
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
                    <div class="title">Fattura</div>
                    <div class="row"><strong>Numero:</strong> {{ $invoice->invoice_number ?? $invoice->id }}</div>
                    <div class="row"><strong>Data:</strong> {{ $invoice->invoice_date ? $invoice->invoice_date->format('d/m/Y') : '' }}</div>
                    <div class="row"><strong>Stato:</strong> {{ $statusLabel }}</div>
                </td>
            </tr>
        </table>
    </div>

    @php
        $ship = $invoice->shippingAddress ?? null;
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

        $cust = $invoice->customer ?? null;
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
        $paymentMethodName = $invoice->paymentMethod?->name ?? $cust?->paymentMethod?->name;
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
                                <div style="margin-top:4px;"><strong>Modalità di pagamento:</strong> {{ $paymentMethodName ?: '-' }}</div>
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

    <div class="page-footer">
        <div class="footer-line">
            <table class="footer-totals">
                <tr>
                    <td class="label" style="width: 80%;">Totale</td>
                    <td class="value" style="width: 20%;">€ {{ number_format($invoice->total, 2, ',', '.') }}</td>
                </tr>
                <tr>
                    <td class="label">Totale IVA</td>
                    <td class="value">€ {{ number_format($totalVat, 2, ',', '.') }}</td>
                </tr>
                <tr>
                    <td class="label">Totale con IVA</td>
                    <td class="value">€ {{ number_format($totalWithVat, 2, ',', '.') }}</td>
                </tr>
            </table>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 42%;">Prodotto</th>
                <th style="width: 8%;">Qtà</th>
                <th style="width: 12%;">Prezzo</th>
                <th style="width: 12%;">Subtotale</th>
                <th style="width: 12%;">IVA (%)</th>
                <th style="width: 14%;">Subtotale (con IVA)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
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
                <td class="right">€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td class="right">€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
                <td class="right">{{ number_format($item->vat_rate ?? 22.00, 2, ',', '.') }}%</td>
                <td class="right">€ {{ number_format( ($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2, ',', '.') }}</td>
            </tr>
            @endforeach

            @if(!$invoice->isAdvance() && $invoice->advanceInvoices->count())
                @foreach($invoice->advanceInvoices as $advance)
                    @php
                        $usedAmount = (float) ($advance->pivot->amount_used ?? ($advance->advance_amount ?? $advance->total ?? 0));
                        $advanceDate = $advance->invoice_date ? $advance->invoice_date->format('d/m/Y') : null;
                    @endphp
                    <tr>
                        <td>
                            <div class="product-name">Acconto compensato</div>
                            <div class="product-meta">
                                Fattura {{ $advance->invoice_number ?: ('#'.$advance->id) }}
                                @if($advanceDate) del {{ $advanceDate }} @endif
                            </div>
                        </td>
                        <td class="right">1</td>
                        <td class="right">- € {{ number_format($usedAmount, 2, ',', '.') }}</td>
                        <td class="right">- € {{ number_format($usedAmount, 2, ',', '.') }}</td>
                        <td class="right">0,00%</td>
                        <td class="right">- € {{ number_format($usedAmount, 2, ',', '.') }}</td>
                    </tr>
                @endforeach
            @endif
        </tbody>
    </table>

    <div>
        <strong>Note:</strong>
        <div style="margin-top:6px;">{{ $invoice->notes ?? '-' }}</div>
    </div>

   <script type="text/php">
    if (isset($pdf)) {
        $generatedAt = "{{ now()->format('d/m/Y H:i') }}";
        $leftText = "Documento generato il " . $generatedAt;
        $size = 8;
        $font = $fontMetrics->get_font("DejaVu Sans", "normal");

        // Posiziona la riga molto in basso per non sovrapporsi ai totali nel footer.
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
