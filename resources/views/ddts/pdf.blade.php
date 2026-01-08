<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DDT PDF</title>
    <style>
        body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 12px; color: #333; }
        .header { text-align: center; margin-bottom: 20px; }
        .company { font-size: 16px; font-weight: 700; }
        .meta { margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; }
        th { background: #f5f5f5; }
        .right { text-align: right; }
        .total-row td { border-top: 2px solid #333; font-weight: 700; }
    </style>
</head>
<body>
    <div class="header">
        <div class="company">La tua Azienda</div>
        <div>Via Esempio 1 — CAP Città — P.IVA 0000000000</div>
    </div>

    <div class="meta">
        <strong>DDT:</strong> {{ $ddt->ddt_number ?? $ddt->id }}<br>
        <strong>Cliente:</strong> {{ optional($ddt->customer)->company_name }}<br>
        <strong>Data:</strong> {{ $ddt->ddt_date ? $ddt->ddt_date->format('d/m/Y') : '' }}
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
            @foreach($ddt->items as $item)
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
                $totalWithVat = $ddt->items->sum(function($it){
                    return ($it->subtotal ?? 0) * (1 + (($it->vat_rate ?? 22.00) / 100));
                });
                $totalVat = $ddt->items->sum(function($it){
                    return ($it->subtotal ?? 0) * (($it->vat_rate ?? 22.00) / 100);
                });
            @endphp
             <tr class="total-row">
                <td colspan="4" class="right">Totale</td>
                <td colspan="2" class="right">€ {{ number_format($ddt->total, 2, ',', '.') }}</td>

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
        <div style="margin-top:6px;">{{ $ddt->notes ?? '-' }}</div>
    </div>

    <div style="position: fixed; bottom: 20px; width: 100%; text-align: center; font-size: 10px; color: #777;">
        Documento generato il {{ now()->format('d/m/Y H:i') }}
    </div>
</body>
</html>
