@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli DDT</h1>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'confirmed' => 'Confermato',
            'sent' => 'Inviato',
            'delivered' => 'Consegnato',
        ];
    @endphp
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">DDT {{ $ddt->ddt_number ?: ('bozza (ID ' . $ddt->id . ')') }}</h5>
            <p class="card-text"><strong>Numero DDT:</strong> {{ $ddt->ddt_number }}</p>
            <p class="card-text"><strong>Cliente:</strong> {{ optional($ddt->customer)->company_name }}</p>
            @php
                $ship = $ddt->shippingAddress ?? null;
                $shipRecipient = $ship && !empty($ship->recipient_name) ? trim((string) $ship->recipient_name) : null;
                $shipStreet = $ship ? trim(($ship->street ?? '') . (empty($ship->street_number) ? '' : ' ' . $ship->street_number)) : null;
                $shipCity = $ship ? trim(($ship->zip_code ?? '') . ' ' . ($ship->city ?? '')) : null;
                if ($ship && !empty($ship->province)) {
                    $shipCity = trim(($shipCity ?? '') . ' (' . strtoupper((string) $ship->province) . ')');
                }
                $shipLine = $ship ? implode(' — ', array_values(array_filter([
                    $shipRecipient,
                    $shipStreet,
                    $ship->additional_info ? (string) $ship->additional_info : null,
                    $shipCity,
                ], fn($v) => $v !== null && trim((string)$v) !== ''))) : null;
            @endphp
            <p class="card-text"><strong>Indirizzo spedizione:</strong> {{ $shipLine ?: '-' }}</p>
            <p class="card-text"><strong>Data:</strong> {{ $ddt->ddt_date ? $ddt->ddt_date->format('d/m/Y') : '' }}</p>
            <p class="card-text"><strong>N. colli:</strong> {{ $ddt->packages_count ?? '-' }}</p>
            <p class="card-text"><strong>Aspetto beni:</strong> {{ $ddt->goods_appearance ?: '-' }}</p>
            <p class="card-text"><strong>Mezzo di trasporto:</strong> {{ $ddt->transportation_method ?: '-' }}</p>
            <p class="card-text"><strong>Porto:</strong> {{ $ddt->freight_type ?: '-' }}</p>
            <p class="card-text"><strong>Causale:</strong> {{ $ddt->reason ?: '-' }}</p>
            <p class="card-text"><strong>Firma Conducente:</strong> {{ $ddt->driver_signature ?: '-' }}</p>
            @if(!empty($ddt->driver_signature_path))
                <p class="card-text">
                    <img src="{{ route('ddts.signature-image', ['ddt' => $ddt, 'kind' => 'driver']) }}" alt="Firma conducente" style="max-height:80px; border:1px solid #ddd; background:#fff;">
                </p>
            @endif
            <p class="card-text"><strong>Firma destinatario:</strong> {{ $ddt->recipient_signature ?: '-' }}</p>
            @if(!empty($ddt->recipient_signature_path))
                <p class="card-text">
                    <img src="{{ route('ddts.signature-image', ['ddt' => $ddt, 'kind' => 'recipient']) }}" alt="Firma destinatario" style="max-height:80px; border:1px solid #ddd; background:#fff;">
                </p>
            @endif
            <p class="card-text"><strong>Tipo DDT:</strong> {{ ($ddt->ddt_type ?? 'normal') === 'third_party_outbound' ? 'Scarico Conto Terzi' : 'Normale' }}</p>
            @if(($ddt->ddt_type ?? 'normal') === 'third_party_outbound')
                <p class="card-text"><strong>Committente:</strong> {{ optional($ddt->principalCustomer)->company_name ?: '-' }}</p>
                <p class="card-text"><strong>DDT Carico:</strong>
                    @if($ddt->inboundDdt && app(\App\Services\TenantFeatures::class)->enabled('third_party'))
                        <a href="{{ route('inbound-ddts.show', $ddt->inboundDdt) }}">{{ $ddt->inboundDdt->document_number }}</a>
                    @elseif($ddt->inboundDdt)
                        {{ $ddt->inboundDdt->document_number }}
                    @else
                        -
                    @endif
                </p>
            @endif
            <p class="card-text"><strong>Totale:</strong>
                <span class="order-total" style="display:inline-block; font-size:1.6rem; font-weight:800; color:#000;">€ {{ number_format($ddt->total, 2, ',', '.') }}</span>
            </p>
            <p class="card-text"><strong>Stato:</strong> {{ $status_it[$ddt->status] ?? $ddt->status }}</p>

            @if($ddt->order)
                <p class="card-text"><strong>Ordine collegato:</strong>
                    <a href="{{ route('orders.show', $ddt->order) }}">{{ $ddt->order->order_number ?: ('#'.$ddt->order->id) }}</a>
                </p>
            @else
                @php
                    $includedOrders = $ddt->items
                        ->map(fn($it) => optional($it->orderItem)->order)
                        ->filter()
                        ->unique('id')
                        ->values();
                @endphp
                @if($includedOrders->count())
                    <p class="card-text"><strong>Ordini inclusi:</strong>
                        @foreach($includedOrders as $order)
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('orders.show', $order) }}">
                                {{ $order->order_number ?: ('#'.$order->id) }}
                            </a>
                        @endforeach
                    </p>
                @endif
            @endif

            @if($ddt->invoice)
                <p class="card-text"><strong>Fattura collegata:</strong>
                    <a href="{{ route('invoices.show', $ddt->invoice) }}">{{ $ddt->invoice->invoice_number ?: ('#'.$ddt->invoice->id) }}</a>
                </p>
            @endif
        </div>
    </div>

    <h3 class="mt-4">Elementi DDT</h3>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Prodotto</th>
                <th>Quantità</th>
                <th>Prezzo</th>
                @if(app(\App\Services\TenantFeatures::class)->enabled('third_party') || $ddt->isThirdPartyOutbound())
                <th>Lavorazione</th>
                @endif
                <th>Subtotale</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ddt->items as $item)
            <tr>
                <td>
                    <div>{{ optional($item->product)->name }}</div>
                    @if($item->serials->count())
                        <div class="small text-muted">Seriali: {{ $item->serials->pluck('serial_number')->implode(', ') }}</div>
                    @endif
                </td>
                <td>{{ $item->quantity }}</td>
                <td>€ {{ number_format($item->price, 2, ',', '.') }}</td>
                @if(app(\App\Services\TenantFeatures::class)->enabled('third_party') || $ddt->isThirdPartyOutbound())
                <td>{{ $item->processing_type ?: '-' }}</td>
                @endif
                <td>€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    @if($ddt->isReadOnly())
        <p class="text-muted mt-3">DDT conto terzi consultabile in sola lettura.</p>
    @elseif(empty($ddt->invoice_id))
        <a href="{{ route('ddts.edit', $ddt) }}" class="btn btn-warning mt-3">Modifica DDT</a>
        <a href="{{ route('ddts.signatures.edit', $ddt) }}" class="btn btn-outline-primary mt-3">Pagina firme</a>
    @else
        <button type="button" class="btn btn-outline-secondary mt-3" disabled title="Le firme non sono modificabili su DDT già fatturati">Pagina firme</button>
    @endif
    <a href="{{ route('ddts.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
    <a href="{{ route('ddts.pdf', $ddt) }}" target="_blank" rel="noopener" class="btn btn-primary mt-3">Stampa PDF</a>
    @unless($ddt->isReadOnly())
        <form action="{{ route('ddts.send_pdf_email', $ddt) }}" method="POST" class="d-inline" onsubmit="return confirm('Inviare il PDF del DDT al cliente via email?')">
            @csrf
            <button type="submit" class="btn btn-outline-primary mt-3">Invia PDF via email</button>
        </form>
    @endunless

    @if(app(\App\Services\TenantFeatures::class)->enabled('workorder'))
        <div class="card mt-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">WorkOrder</h5>
                    @unless($ddt->isReadOnly())
                        <a href="{{ route('ddts.work-order.edit', $ddt) }}" class="btn btn-outline-dark btn-sm">
                            Gestisci WorkOrder
                        </a>
                    @endunless
                </div>

                @php
                    $wo = $ddt->workOrder;
                    $minutes = $wo ? (int) ($wo->timeEntries->sum('minutes')) : 0;
                    $hours = floor($minutes / 60);
                    $mins = $minutes % 60;
                @endphp

                @if($wo)
                    <p class="mt-3 mb-1"><strong>Stato:</strong> {{ $wo->status }}</p>
                    <p class="mb-1"><strong>Team:</strong> {{ optional($wo->team)->name ?: '-' }}</p>
                    <p class="mb-1"><strong>Operai:</strong>
                        @if($wo->workers && $wo->workers->count())
                            {{ $wo->workers->pluck('name')->implode(', ') }}
                        @else
                            -
                        @endif
                    </p>
                    <p class="mb-1"><strong>Ore totali:</strong> {{ sprintf('%d:%02d', $hours, $mins) }}</p>
                    <p class="mb-0"><strong>Firma cliente:</strong> {{ $wo->signature ? 'Presente' : 'Non presente' }}</p>
                @else
                    <p class="mt-3 mb-0 text-muted">Nessuna WorkOrder collegata (verrà creata aprendo “Gestisci WorkOrder”).</p>
                @endif

                <div class="mt-3">
                    <small class="text-muted">Portale operai: <a href="{{ route('wo.login') }}" target="_blank" rel="noopener">{{ route('wo.login') }}</a></small>
                </div>
            </div>
        </div>
    @endif

    @if(!$ddt->invoice_id)
        <form method="POST" action="{{ route('invoices.from_ddts') }}" class="d-inline">
            @csrf
            <input type="hidden" name="ddt_ids[]" value="{{ $ddt->id }}">
            <button type="submit" class="btn btn-success mt-3">Crea Fattura da questo DDT</button>
        </form>
    @endif
</div>
@endsection
