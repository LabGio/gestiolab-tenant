@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Fattura</h1>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'sent' => 'Inviata',
            'paid' => 'Pagata',
        ];
    @endphp
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Fattura {{ $invoice->invoice_number ? $invoice->invoice_number : $invoice->id }}</h5>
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
            <p class="card-text"><strong>Data:</strong> {{ $invoice->invoice_date ? $invoice->invoice_date->format('d/m/Y') : '' }}</p>
            <p class="card-text"><strong>Totale:</strong>
                <span class="order-total" style="display:inline-block; font-size:1.6rem; font-weight:800; color:#000;">€ {{ number_format($invoice->total, 2, ',', '.') }}</span>
            </p>
            <p class="card-text"><strong>Stato:</strong> {{ $status_it[$invoice->status] ?? $invoice->status }}</p>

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
                <td>{{ optional($item->product)->name }}</td>
                <td>{{ $item->quantity }}</td>
                <td>€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td>€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <a href="{{ route('invoices.edit', $invoice) }}" class="btn btn-warning mt-3">Modifica Fattura</a>
    <a href="{{ route('invoices.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
    <a href="{{ route('invoices.pdf', $invoice) }}" target="_blank" rel="noopener" class="btn btn-primary mt-3">Stampa PDF</a>
</div>

@endsection
