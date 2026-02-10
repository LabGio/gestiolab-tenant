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
                                        $shipped = (int) (($shippedByInvoiceItemId[$item->id] ?? 0));
                                        $remaining = max(0, (int) $item->quantity - $shipped);
                                    @endphp
                                    <tr>
                                        <td>{{ optional($item->product)->name }}</td>
                                        <td>{{ $item->quantity }}</td>
                                        <td>{{ $shipped }}</td>
                                        <td>{{ $remaining }}</td>
                                        <td style="max-width:160px;">
                                            <input type="number" min="0" step="1" max="{{ $remaining }}" name="ship[{{ $item->id }}]" class="form-control form-control-sm" value="{{ $remaining }}">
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
</div>

@endsection
