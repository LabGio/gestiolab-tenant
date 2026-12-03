<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Preventivo PDF</title>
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

        .product-name { font-weight: 700; }
        .product-meta { font-size: 10px; color: #555; margin-top: 2px; }
        .product-desc { font-size: 10px; color: #555; margin-top: 3px; word-wrap: break-word; }

        /* DomPDF: ripeti intestazione tabella su ogni pagina */
        thead { display: table-header-group; }

        /* Evita che una singola riga venga spezzata tra pagine (quando possibile) */
        tr { page-break-inside: avoid; }

        /* Header/Footer ripetuti su ogni pagina (DomPDF) */
        .page-header { position: fixed; top: -115px; left: 0; right: 0; }
        .page-footer { position: fixed; bottom: -90px; left: 0; right: 0; }

        .footer-line { border-top: 1px solid #ddd; margin-top: 6px; padding-top: 6px; }
        .footer-totals { width: 100%; border-collapse: collapse; margin: 0; }
        .footer-totals td { border: none; padding: 1px 0; }
        .footer-totals .label { text-align: right; padding-right: 10px; font-weight: 700; }
        .footer-totals .value { text-align: right; white-space: nowrap; }
        .footer-meta { text-align: center; font-size: 10px; color: #777; margin-top: 6px; }
    </style>
</head>
<body>
    @if(!$quote->quote_number)
        <div style="text-align: center; font-size: 20px; font-weight: bold;">BOZZA - NON CONFERMATO</div>
    @endif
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
        $totalWithVat = $quote->items->sum(function($it){
            return ($it->subtotal ?? 0) * (1 + (($it->vat_rate ?? 22.00) / 100));
        });
        $totalVat = $quote->items->sum(function($it){
            return ($it->subtotal ?? 0) * (($it->vat_rate ?? 22.00) / 100);
        });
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
                    <div class="title">Preventivo</div>
                    <div class="row"><strong>Numero:</strong> {{ $quote->quote_number ?: 'Non assegnato' }}</div>
                    <div class="row"><strong>Data:</strong> {{ $quote->quote_date ? $quote->quote_date->format('d/m/Y') : '' }}</div>
                    <div class="row"><strong>Cliente:</strong> {{ optional($quote->customer)->company_name ?: '-' }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="page-footer">
        <div class="footer-line">
            <table class="footer-totals">
                <tr>
                    <td class="label" style="width: 80%;">Totale</td>
                    <td class="value" style="width: 20%;">€ {{ number_format($quote->total, 2, ',', '.') }}</td>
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
                <th style="width: 44%;">Prodotto</th>
                <th style="width: 7%;">Qtà</th>
                <th style="width: 14%;">Prezzo</th>
                <th style="width: 17%;">Subtotale</th>
                <th style="width: 18%;">Subtotale (con IVA)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($quote->items as $item)
            <tr>
                @php
                    $productName = $item->nameproduct ?: optional($item->product)->name;
                    $barcode = $item->barcode ?: optional($item->product)->barcode;
                    $description = $item->description ?: optional($item->product)->description;
                @endphp
                <td>
                    <div class="product-name">{{ $productName ?: '-' }}</div>
                    @if(!empty($barcode))
                        <div class="product-meta">Barcode: {{ $barcode }}</div>
                    @endif
                    @if(!empty($description))
                        <div class="product-desc">{!! nl2br(e($description)) !!}</div>
                    @endif
                </td>
                <td class="right">{{ $item->quantity }}</td>
                <td class="right">€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td class="right">€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
                <td class="right">€ {{ number_format( ($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div>
        <strong>Note:</strong>
        <div style="margin-top:6px;">{{ $quote->notes ?? '-' }}</div>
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
