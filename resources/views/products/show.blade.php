@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Prodotto</h1>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-body">
            <h5 class="card-title">{{ $product->name }}</h5>
                <p class="card-text"><strong>Codice interno:</strong> {{ $product->sku }}</p>
                <p class="card-text"><strong>Barcode:</strong> {{ $product->barcode }}</p>
                <p class="card-text"><strong>Descrizione:</strong> {{ $product->description }}</p>
                <p class="card-text"><strong>Prezzo di costo:</strong> € {{ number_format($product->cost_price ?? 0, 2, ',', '.') }}</p>
                <p class="card-text"><strong>Ultimo acquisto:</strong>
                    @if($latestPurchaseLine && $latestPurchaseLine->prezzo_unitario !== null)
                        € {{ number_format((float) $latestPurchaseLine->prezzo_unitario, 2, ',', '.') }}
                        <span class="text-muted">
                            del {{ optional($latestPurchaseLine->receivedInvoice?->invoice_date)->format('d/m/Y') ?? '—' }}
                            @if($latestPurchaseLine->receivedInvoice?->supplier_name)
                                · {{ $latestPurchaseLine->receivedInvoice->supplier_name }}
                            @endif
                        </span>
                    @else
                        —
                    @endif
                </p>
                <p class="card-text"><strong>Prezzo di vendita:</strong> <span class="order-total" style="font-size:1.15rem; font-weight:700; color:#000;">€ {{ number_format($product->selling_price, 2, ',', '.') }}</span></p>
                <p class="card-text"><strong>IVA:</strong> {{ $product->vat_rate }}%</p>
                @if((float) $product->vat_rate === 0.0)
                    <p class="card-text"><strong>Natura IVA:</strong> {{ $product->nature?->nome ?? '—' }}</p>
                @endif
                <p class="card-text"><strong>Disponibilità:</strong> {{ number_format((float) $product->stock, 3, ',', '.') }}</p>
                <p class="card-text"><strong>Soglia sottoscorta:</strong> {{ number_format((float) $product->minimum_stock, 3, ',', '.') }}</p>
                <p class="card-text"><strong>Gestione magazzino:</strong> {{ $product->tracks_stock ? 'Attiva' : 'Non attiva' }}</p>
                <p class="card-text"><strong>Attivo:</strong> {{ $product->is_active ? 'Sì' : 'No' }}</p>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>Storico acquisti da fatture passive</strong>
            <span class="text-muted">Totale righe: {{ $purchaseHistory->count() }}</span>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th style="width: 140px;">Data</th>
                            <th>Fornitore</th>
                            <th style="width: 180px;">Fattura</th>
                            <th>Descrizione riga</th>
                            <th style="width: 110px;">Qta</th>
                            <th style="width: 140px;">Prezzo</th>
                            <th style="width: 140px;">Imponibile</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($purchaseHistory as $line)
                            <tr>
                                <td>{{ optional($line->receivedInvoice?->invoice_date)->format('d/m/Y') ?? '—' }}</td>
                                <td>{{ $line->receivedInvoice?->supplier_name ?? '—' }}</td>
                                <td>
                                    <a href="{{ route('passive-invoices.show', $line->receivedInvoice) }}" class="text-decoration-none">
                                        {{ $line->receivedInvoice->invoice_number ?: ('ID ' . $line->receivedInvoice->id) }}
                                    </a>
                                </td>
                                <td>{{ $line->descrizione ?: '—' }}</td>
                                <td>{{ $line->quantita !== null ? number_format((float) $line->quantita, 3, ',', '.') : '—' }}</td>
                                <td>{{ $line->prezzo_unitario !== null ? '€ ' . number_format((float) $line->prezzo_unitario, 2, ',', '.') : '—' }}</td>
                                <td>{{ $line->imponibile !== null ? '€ ' . number_format((float) $line->imponibile, 2, ',', '.') : '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-muted">Nessuna riga di fattura passiva collegata a questo prodotto.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>Serial number</strong>
            <span class="text-muted">Totale: {{ $product->serials->count() }}</span>
        </div>
        <div class="card-body">
            <form action="{{ route('products.serials.store', $product) }}" method="POST" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-4">
                    <label for="serial_number" class="form-label mb-0">Serial number</label>
                    <input type="text" class="form-control" id="serial_number" name="serial_number" value="{{ old('serial_number') }}" required>
                </div>
                <div class="col-12 col-md-3">
                    <label for="status" class="form-label mb-0">Stato</label>
                    <select class="form-select" id="status" name="status">
                        @php($statuses = ['available' => 'Disponibile', 'shipped' => 'Spedito', 'sold' => 'Venduto', 'reserved' => 'Riservato', 'returned' => 'Reso', 'defective' => 'Difettoso'])
                        @foreach($statuses as $key => $label)
                            <option value="{{ $key }}" {{ old('status', 'available') === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label for="notes" class="form-label mb-0">Note</label>
                    <input type="text" class="form-control" id="notes" name="notes" value="{{ old('notes') }}">
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary">Aggiungi</button>
                </div>
            </form>

            <div class="table-responsive mt-3">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th style="width: 220px;">Serial</th>
                            <th style="width: 170px;">Stato</th>
                            <th style="width: 220px;">Documento</th>
                            <th style="width: 220px;">Venduto il</th>
                            <th>Note</th>
                            <th style="width: 200px; text-align: right;">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($product->serials as $serial)
                            <tr>
                                <td>{{ $serial->serial_number }}</td>
                                <td>
                                    <select name="status" class="form-select form-select-sm" style="max-width: 160px;" form="serial-form-{{ $serial->id }}">
                                        @foreach($statuses as $key => $label)
                                            <option value="{{ $key }}" {{ $serial->status === $key ? 'selected' : '' }}>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    @if($serial->invoice_id)
                                        <div>
                                            <a href="{{ route('invoices.show', $serial->invoice_id) }}" class="text-decoration-none">Fattura #{{ $serial->invoice_id }}</a>
                                        </div>
                                    @endif
                                    @if($serial->received_invoice_id)
                                        <div>
                                            <a href="{{ route('passive-invoices.show', $serial->received_invoice_id) }}" class="text-decoration-none">Passiva #{{ $serial->received_invoice_id }}</a>
                                        </div>
                                    @endif
                                    @if(!$serial->invoice_id && !$serial->received_invoice_id)
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <input type="date" name="sold_at" class="form-control form-control-sm serial-sold-at" form="serial-form-{{ $serial->id }}" value="{{ $serial->sold_at ? $serial->sold_at->toDateString() : '' }}">
                                </td>
                                <td>
                                    <input type="text" name="notes" class="form-control form-control-sm" form="serial-form-{{ $serial->id }}" value="{{ $serial->notes }}" placeholder="Note...">
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <form id="serial-form-{{ $serial->id }}" action="{{ route('products.serials.update', [$product, $serial]) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="serial_number" value="{{ $serial->serial_number }}">
                                        <button type="submit" class="btn btn-sm btn-outline-primary">Salva</button>
                                    </form>
                                    <form action="{{ route('products.serials.destroy', [$product, $serial]) }}" method="POST" class="d-inline" onsubmit="return confirm('Eliminare questo serial number?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-muted">Nessun serial number registrato per questo prodotto.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <a href="{{ route('stock-movements.index', ['product_id' => $product->id]) }}" class="btn btn-outline-primary mt-3">Movimenti magazzino</a>
    <a href="{{ route('products.edit', $product) }}" class="btn btn-warning mt-3">Modifica</a>
    <a href="{{ route('products.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
</div>
@endsection

@section('scripts')
<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof flatpickr !== 'function') return;

    document.querySelectorAll('input.serial-sold-at').forEach(function(el) {
        flatpickr(el, {
            altInput: true,
            altFormat: 'd/m/Y',
            dateFormat: 'Y-m-d',
            locale: 'it',
            allowInput: true
        });
    });
});
</script>
@endsection
