@extends('layouts.app')

@section('title', 'Invia Fattura a FatturaPA')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <div class="text-muted small">
                <a href="{{ route('invoices.index') }}" class="text-decoration-none">Fatture</a>
                <span class="mx-1">/</span>
                <a href="{{ route('fatturapa.dashboard') }}" class="text-decoration-none">FatturaPA</a>
            </div>
            <h1 class="mb-0">Invia a FatturaPA</h1>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Torna alla fattura
            </a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title mb-3">Dettagli</h5>

                    <div class="row g-2">
                        <div class="col-6">
                            <div class="text-muted small">Numero</div>
                            <div class="fw-semibold">{{ $invoice->invoice_number }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted small">Data</div>
                            <div class="fw-semibold">{{ $invoice->invoice_date?->format('d/m/Y') ?? '-' }}</div>
                        </div>
                        <div class="col-12">
                            <div class="text-muted small">Cliente</div>
                            <div class="fw-semibold">{{ $invoice->customer->company_name ?? '-' }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted small">Totale</div>
                            <div class="fw-semibold">€ {{ number_format($invoice->total ?? 0, 2, ',', '.') }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted small">Articoli</div>
                            <div class="fw-semibold">{{ $invoice->items->count() }}</div>
                        </div>
                    </div>

                    @if(!empty($invoice->fatturapa_error_message))
                        <div class="alert alert-warning mt-3 mb-0">
                            <div class="fw-semibold mb-1">Ultimo errore invio</div>
                            <div>{{ $invoice->fatturapa_error_message }}</div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="alert alert-info mt-3">
                <div class="fw-semibold mb-1">Cosa succede premendo “Invia”</div>
                <ul class="mb-0">
                    <li>Generazione XML nel formato FatturaPA</li>
                    <li>Upload e trasmissione allo SDI (Sistema di Interscambio)</li>
                    <li>Archiviazione XML e tracciamento stato in GestioLab</li>
                </ul>
            </div>

            <form action="{{ route('fatturapa.send', $invoice) }}" method="POST" class="mt-3">
                @csrf
                <div class="d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-send me-1"></i> Invia a FatturaPA
                    </button>
                    @if((bool) config('features.fatturapa_send'))
                        <a href="{{ route('fatturapa.to-send') }}" class="btn btn-outline-secondary">
                            Vai a “Da inviare"
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <div class="col-12 col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title mb-3">Articoli</h5>

                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Articolo</th>
                                    <th class="text-end">Qtà</th>
                                    <th class="text-end">Subtotale</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($invoice->items as $item)
                                    <tr>
                                        <td>
                                            {{ $item->product_name ?? $item->product->name ?? '-' }}
                                            <div class="text-muted small">
                                                € {{ number_format($item->price ?? 0, 2, ',', '.') }}
                                            </div>
                                        </td>
                                        <td class="text-end">{{ $item->quantity }}</td>
                                        <td class="text-end fw-semibold">€ {{ number_format($item->subtotal ?? 0, 2, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
