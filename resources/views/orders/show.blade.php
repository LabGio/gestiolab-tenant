@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Ordine</h1>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'pending' => 'In attesa',
            'processing' => 'In lavorazione',
            'shipped' => 'Spedito',
            'delivered' => 'Consegnato',
        ];
    @endphp
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Ordine {{ $order->order_number ?: ('bozza (ID ' . $order->id . ')') }}</h5>
            <p class="card-text"><strong>Numero Ordine:</strong> {{ $order->order_number }}</p>
            <p class="card-text"><strong>Cliente:</strong> {{ $order->customer->company_name }}</p>
            <p class="card-text"><strong>Data Ordine:</strong> {{ $order->order_date ? $order->order_date->format('d/m/Y') : '' }}</p>
            <p class="card-text"><strong>Totale:</strong>
                <span class="order-total" style="display:inline-block; font-size:1.6rem; font-weight:800; color:#000;">€ {{ number_format($order->total, 2, ',', '.') }}</span>
            </p>
            <p class="card-text"><strong>Stato:</strong> {{ $status_it[$order->status] ?? $order->status }}</p>
            @if(!empty($order->notes))
                <p class="card-text"><strong>Note:</strong> {!! nl2br(e($order->notes)) !!}</p>
            @endif
        </div>
    </div>

    <h3 class="mt-4">Documenti collegati</h3>
    <div class="card mb-4">
        <div class="card-body">
            <div class="mb-2">
                <strong>DDT:</strong>
                @php $linkedDdts = isset($ddts) ? $ddts : ($order->ddts ?? collect()); @endphp
                @if($linkedDdts && $linkedDdts->count())
                    @foreach($linkedDdts as $ddt)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('ddts.show', $ddt) }}">
                            {{ $ddt->ddt_number ?: ('#'.$ddt->id) }}
                        </a>
                    @endforeach
                @else
                    <span class="text-muted">Nessun DDT.</span>
                @endif
            </div>
            <div>
                <strong>Fattura:</strong>
                @if($order->invoice)
                    <a class="btn btn-sm btn-outline-success" href="{{ route('invoices.show', $order->invoice) }}">
                        {{ $order->invoice->invoice_number ?: ('#'.$order->invoice->id) }}
                    </a>
                @else
                    <span class="text-muted">Nessuna fattura.</span>
                @endif
            </div>
        </div>
    </div>
    <h3 class="mt-4">Elementi dell'Ordine</h3>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Prodotto</th>
                <th>Quantità</th>
                <th>Spedita</th>
                <th>Residua</th>
                <th>Prezzo</th>
                <th>Subtotale</th>
            </tr>
        </thead>
        <tbody>
            @foreach($order->items as $item)
            <tr>
                <td>{{ $item->product->name }}</td>
                <td>{{ $item->quantity }}</td>
                <td>{{ $item->shipped_quantity }}</td>
                <td>{{ $item->remaining_quantity }}</td>
                <td>€ {{ number_format($item->price, 2, ',', '.') }}</td>
                <td>€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    @php
        $hasRemaining = $order->items->sum(fn($i) => $i->remaining_quantity) > 0;
    @endphp

    <h3 class="mt-4">Crea DDT da Ordine</h3>
    @if($hasRemaining)
        <form method="POST" action="{{ route('orders.ddts.store', $order) }}" class="card mb-4">
            @csrf
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Data DDT (opzionale)</label>
                    <input type="date" name="ddt_date" class="form-control" value="{{ now()->toDateString() }}">
                </div>
                <div class="mb-3">
                    <label class="form-label">Note (opzionale)</label>
                    <textarea name="notes" class="form-control" rows="2"></textarea>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Prodotto</th>
                                <th>Residua</th>
                                <th>Da spedire</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->items as $item)
                                <tr>
                                    <td>{{ $item->product->name }}</td>
                                    <td>{{ $item->remaining_quantity }}</td>
                                    <td style="max-width:140px;">
                                        <input type="number" min="0" step="0.001" name="ship[{{ $item->id }}]" class="form-control form-control-sm" value="{{ $item->remaining_quantity }}">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <button type="submit" class="btn btn-primary">Crea DDT</button>
            </div>
        </form>

        @if(!$order->invoice)
            <h3 class="mt-4">Crea Fattura da Ordine (DDT automatico)</h3>
            <form method="POST" action="{{ route('orders.invoices.store', $order) }}" class="mb-4">
                @csrf
                <button type="submit" class="btn btn-success">Crea Fattura</button>
            </form>
        @endif
    @else
        <div class="alert alert-info">Nessuna quantità residua da spedire: non è possibile creare un nuovo DDT da questo ordine.</div>
    @endif

    @if(!$order->invoice && $linkedDdts && $linkedDdts->whereNull('invoice_id')->count())
        <h3 class="mt-4">Crea Fattura da DDT</h3>
        <form method="POST" action="{{ route('invoices.from_ddts') }}" class="card mb-4">
            @csrf
            <div class="card-body">
                <div class="mb-2">Seleziona 1 o più DDT non fatturati:</div>
                @foreach($linkedDdts->whereNull('invoice_id') as $ddt)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="ddt_ids[]" value="{{ $ddt->id }}" id="ddt_{{ $ddt->id }}">
                        <label class="form-check-label" for="ddt_{{ $ddt->id }}">
                            {{ $ddt->ddt_number ?: ('#'.$ddt->id) }} ({{ $ddt->ddt_date ? $ddt->ddt_date->format('d/m/Y') : '' }})
                        </label>
                    </div>
                @endforeach

                <button type="submit" class="btn btn-success mt-3">Crea Fattura dai DDT selezionati</button>
            </div>
        </form>
    @endif
    <a href="{{ route('orders.edit', $order) }}" class="btn btn-warning mt-3">Modifica Ordine</a>
    <a href="{{ route('orders.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
    <a href="{{ route('orders.pdf', $order) }}" target="_blank" rel="noopener" class="btn btn-primary mt-3">Stampa PDF</a>
</div>
@endsection
