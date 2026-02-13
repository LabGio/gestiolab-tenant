@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1><i class="bi bi-file-earmark-text me-2"></i>Fattura ricevuta</h1>
            <div class="text-muted">{{ $invoice->invoice_number ?: ('ID ' . $invoice->id) }} — {{ $invoice->supplier_name ?: 'Fornitore N/D' }}</div>
        </div>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('passive-invoices.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Torna alla lista
            </a>
            <a href="{{ route('passive-invoices.download-xml', $invoice) }}" class="btn btn-outline-primary">
                <i class="bi bi-download"></i> Scarica XML
            </a>
        </div>
    </div>

    @php
        $badge = match($invoice->status) {
            'received' => 'bg-warning text-dark',
            'processed' => 'bg-success',
            'archived' => 'bg-secondary',
            default => 'bg-light text-dark'
        };
    @endphp

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Dati principali</span>
                    <span class="badge {{ $badge }}">{{ strtoupper($invoice->status ?? 'N/A') }}</span>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <div class="text-muted small">Numero</div>
                            <div class="fw-semibold">{{ $invoice->invoice_number ?: 'N/D' }}</div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="text-muted small">Data</div>
                            <div class="fw-semibold">{{ $invoice->invoice_date?->format('d/m/Y') ?? 'N/D' }}</div>
                        </div>
                        <div class="col-12">
                            <div class="text-muted small">Fornitore</div>
                            <div class="fw-semibold">{{ $invoice->supplier_name ?: 'N/D' }}</div>
                            <div class="text-muted">P.IVA: {{ $invoice->supplier_vat ?: 'N/D' }}</div>
                            @if($invoice->supplier_address)
                                <div class="text-muted">{{ $invoice->supplier_address }}</div>
                            @endif
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="text-muted small">Imponibile</div>
                            <div class="fw-semibold">€ {{ number_format((float)$invoice->subtotal, 2, ',', '.') }}</div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="text-muted small">IVA</div>
                            <div class="fw-semibold">€ {{ number_format((float)$invoice->vat_amount, 2, ',', '.') }}</div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="text-muted small">Totale</div>
                            <div class="fw-semibold">€ {{ number_format((float)$invoice->total, 2, ',', '.') }}</div>
                        </div>
                    </div>

                    @if($invoice->notes)
                        <hr>
                        <div>
                            <div class="text-muted small">Note</div>
                            <div>{{ $invoice->notes }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Azioni</div>
                <div class="card-body d-grid" style="gap: .5rem;">
                    @if($invoice->status === 'received')
                        <form method="POST" action="{{ route('passive-invoices.process', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-success" onclick="return confirm('Processare questa fattura?')">
                                <i class="bi bi-check2-circle"></i> Processa
                            </button>
                        </form>
                    @endif

                    @if(in_array($invoice->status, ['processed', 'received'], true))
                        <form method="POST" action="{{ route('passive-invoices.archive', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-dark" onclick="return confirm('Archiviare questa fattura?')">
                                <i class="bi bi-archive"></i> Archivia
                            </button>
                        </form>
                    @endif

                    <a href="{{ route('passive-invoices.index', ['status' => $invoice->status]) }}" class="btn btn-outline-secondary">
                        <i class="bi bi-funnel"></i> Vedi stesso stato
                    </a>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">Collega a cliente</div>
                <div class="card-body">
                    @if($invoice->customer)
                        <div class="mb-2">
                            <div class="text-muted small">Attualmente collegata a</div>
                            <div class="fw-semibold">
                                <a href="{{ route('customers.show', $invoice->customer) }}" class="text-decoration-none">
                                    {{ $invoice->customer->company_name }}
                                </a>
                            </div>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('passive-invoices.link-customer', $invoice) }}">
                        @csrf
                        <label class="form-label">Cliente</label>
                        <select name="customer_id" class="form-select" required>
                            <option value="" disabled selected>Seleziona...</option>
                            @foreach(($customers ?? []) as $customer)
                                <option value="{{ $customer->id }}" {{ (int)$invoice->customer_id === (int)$customer->id ? 'selected' : '' }}>
                                    {{ $customer->company_name }}{{ $customer->vat_number ? ' — ' . $customer->vat_number : '' }}
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-primary mt-2">
                            <i class="bi bi-link-45deg"></i> Collega
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">Allegati (da XML)</div>
        <div class="card-body">
            @if(!empty($attachments))
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th style="width: 140px;">Formato</th>
                                <th>Descrizione</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($attachments as $a)
                                <tr>
                                    <td>{{ $a['nome_attacco'] ?? 'N/D' }}</td>
                                    <td>{{ $a['formato_attacco'] ?? 'N/D' }}</td>
                                    <td>{{ $a['descrizione_attacco'] ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-muted">Nessun allegato rilevato nel file XML.</div>
            @endif
        </div>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="card-header bg-white fw-semibold">Notifiche FatturaPA (Pool)</div>
        <div class="card-body">
            @php($notifications = $notifications ?? [])

            @if(empty($notifications) || (is_countable($notifications) && count($notifications) === 0))
                <div class="text-muted">Nessuna notifica collegata a questa fattura ricevuta.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th style="width: 170px;">Quando</th>
                                <th style="width: 180px;">Tipo</th>
                                <th>ID</th>
                                <th>File</th>
                                <th>Descrizione</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($notifications as $n)
                                <tr>
                                    <td>{{ optional($n->received_at)->format('d/m/Y H:i') ?? 'N/D' }}</td>
                                    <td><span class="badge bg-light text-dark">{{ $n->notification_type }}</span></td>
                                    <td class="text-muted">{{ $n->fatturapa_notification_id }}</td>
                                    <td class="text-muted">{{ $n->file_name ?? '—' }}</td>
                                    <td>{{ $n->description ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="card-header bg-white fw-semibold">Serial number (carico da fattura ricevuta)</div>
        <div class="card-body">
            <form method="POST" action="{{ route('passive-invoices.serials.store', $invoice) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-4">
                    <label class="form-label mb-0">Prodotto</label>
                    <select name="product_id" class="form-select" required>
                        <option value="" disabled selected>Seleziona...</option>
                        @foreach(($products ?? []) as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}{{ $p->sku ? ' — ' . $p->sku : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label mb-0">Serial number (uno per riga)</label>
                    <textarea name="serial_numbers" class="form-control" rows="3" placeholder="SN001\nSN002\nSN003" required></textarea>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i> Aggiungi
                    </button>
                </div>
                <div class="col-12">
                    <label class="form-label mb-0">Note (opzionali)</label>
                    <input type="text" name="notes" class="form-control" placeholder="es. lotto/packing list">
                </div>
            </form>

            <div class="table-responsive mt-3">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Prodotto</th>
                            <th style="width: 220px;">Serial</th>
                            <th style="width: 160px;">Stato</th>
                            <th>Note</th>
                            <th style="width: 140px; text-align:right;">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($invoice->serials as $s)
                            <tr>
                                <td>{{ optional($s->product)->name }}</td>
                                <td>{{ $s->serial_number }}</td>
                                <td>{{ $s->status }}</td>
                                <td>{{ $s->notes }}</td>
                                <td style="text-align:right;">
                                    <form method="POST" action="{{ route('passive-invoices.serials.destroy', [$invoice, $s]) }}" class="d-inline" onsubmit="return confirm('Scollegare questo serial dalla fattura ricevuta?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Scollega</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-muted">Nessun serial number collegato a questa fattura ricevuta.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    try {
        const el = document.querySelector('select[name="customer_id"]');
        if (el && window.TomSelect && !el.classList.contains('ts-initialized')) {
            new TomSelect(el, { create: false, allowEmptyOption: true, maxOptions: 1000 });
            el.classList.add('ts-initialized');
        }
    } catch (e) {
        // ignore
    }
});
</script>
@endsection
