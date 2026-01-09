<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fattura PDF</title>
    <style>
        body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 12px; color: #333; }
        .header { text-align: center; margin-bottom: 20px; }
        .company { font-size: 16px; font-weight: 700; }
        .meta { margin-bottom: 10px; }
        .logo { margin-bottom: 10px; }
        .logo img { max-height: 60px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; }
        th { background: #f5f5f5; }
        .right { text-align: right; }
        .total-row td { border-top: 2px solid #333; font-weight: 700; }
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
                if (strpos($rel, 'storage/') === 0) {
                    $logoSrc = public_path($rel);
                } else {
                    $logoSrc = public_path('storage/' . $rel);
                }
            }
        }
    @endphp
    <div class="header">
        @if($logoSrc)
            <div class="logo">
                <img src="{{ $logoSrc }}" alt="Logo Azienda">
            </div>
        @endif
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
    </div>

    <div class="meta">
        <strong>Fattura:</strong> {{ $invoice->invoice_number ?? $invoice->id }}<br>
        <strong>Cliente:</strong> {{ optional($invoice->customer)->company_name }}<br>
        <strong>Data:</strong> {{ $invoice->invoice_date ? $invoice->invoice_date->format('d/m/Y') : '' }}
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
                <td>{{ optional($item->product)->name }}</td>
                <td class="right">{{ $item->quantity }}</td>
                <td class="right">€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td class="right">€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
                <td class="right">{{ number_format($item->vat_rate ?? 22.00, 2, ',', '.') }}%</td>
                <td class="right">€ {{ number_format( ($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            @php
                $totalWithVat = $invoice->items->sum(function($it){
                    return ($it->subtotal ?? 0) * (1 + (($it->vat_rate ?? 22.00) / 100));
                });
                $totalVat = $invoice->items->sum(function($it){
                    return ($it->subtotal ?? 0) * (($it->vat_rate ?? 22.00) / 100);
                });
            @endphp
            <tr class="total-row">
                <td colspan="4" class="right">Totale</td>
                <td colspan="2" class="right">€ {{ number_format($invoice->total, 2, ',', '.') }}</td>

            </tr>
            <tr class="total-row">
                <td colspan="4" class="right">Totale IVA</td>
                <td colspan="2" class="right">€ {{ number_format($totalVat, 2, ',', '.') }}</td>

            </tr>
            <tr class="total-row">
                <td colspan="4" class="right">Totale con IVA</td>
                <td colspan="2" class="right">€ {{ number_format($totalWithVat, 2, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <div>
        <strong>Note:</strong>
        <div style="margin-top:6px;">{{ $invoice->notes ?? '-' }}</div>
    </div>

    <div style="position: fixed; bottom: 20px; width: 100%; text-align: center; font-size: 10px; color: #777;">
        Documento generato il {{ now()->format('d/m/Y H:i') }}
    </div>
</body>
</html>
