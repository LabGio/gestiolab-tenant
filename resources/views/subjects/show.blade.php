@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="mb-0">Scheda anagrafica</h1>
        <div class="d-flex gap-2">
            <a href="{{ route('subjects.edit', $subject) }}" class="btn btn-warning">Modifica</a>
            <a href="{{ route('subjects.index') }}" class="btn btn-outline-secondary">Lista anagrafiche</a>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-12 col-md-6"><strong>Ragione Sociale:</strong> {{ $subject->company_name }}</div>
                <div class="col-12 col-md-3"><strong>Codice:</strong> {{ $subject->customer_code ?: '-' }}</div>
                <div class="col-12 col-md-3"><strong>Stato:</strong> {{ $subject->status }}</div>
                <div class="col-12 col-md-6"><strong>Ruoli:</strong>
                    @if($subject->is_customer)<span class="badge bg-primary ms-1">Cliente</span>@endif
                    @if($subject->is_supplier)<span class="badge bg-warning text-dark ms-1">Fornitore</span>@endif
                </div>
                <div class="col-12 col-md-6"><strong>Email:</strong> {{ $subject->email ?: '-' }}</div>
                <div class="col-12 col-md-6"><strong>PEC:</strong> {{ $subject->pec ?: '-' }}</div>
                <div class="col-12 col-md-4"><strong>P.IVA:</strong> {{ $subject->vat_number ?: '-' }}</div>
                <div class="col-12 col-md-4"><strong>CF:</strong> {{ $subject->tax_code ?: '-' }}</div>
                <div class="col-12 col-md-4"><strong>Telefono:</strong> {{ $subject->phone ?: '-' }}</div>
                <div class="col-12 col-md-6"><strong>Codice destinatario:</strong> {{ $subject->sdi_code ?: '-' }}</div>
                <div class="col-12 col-md-6"><strong>Modalità pagamento:</strong> {{ $subject->paymentMethod?->name ?: '-' }}</div>
                <div class="col-12 col-md-6"><strong>Protocollo dichiarazione d'intento:</strong> {{ $subject->dichiarazione_intento_protocollo ?: '-' }}</div>
                <div class="col-12 col-md-6"><strong>Data dichiarazione d'intento:</strong> {{ optional($subject->dichiarazione_intento_data)->format('d/m/Y') ?: '-' }}</div>
                <div class="col-12"><strong>Note:</strong> {{ $subject->notes ?: '-' }}</div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Indirizzi</span>
                    <a href="{{ route('addresses.create', ['subject_id' => $subject->id]) }}" class="btn btn-sm btn-outline-primary">Aggiungi</a>
                </div>
                <div class="card-body">
                    @forelse($subject->addresses as $address)
                        <div class="mb-2 d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold">{{ implode(', ', $address->address_type_labels) ?: '-' }}</div>
                                <div class="text-muted small">{{ trim(($address->street ?? '') . ' ' . ($address->street_number ?? '')) }}, {{ $address->zip_code }} {{ $address->city }}</div>
                            </div>
                            <div class="d-flex gap-1">
                                <a href="{{ route('addresses.edit', $address) }}" class="btn btn-sm btn-outline-warning">Modifica</a>
                                <form action="{{ route('addresses.destroy', $address) }}" method="POST" onsubmit="return confirm('Eliminare l\'indirizzo selezionato?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="text-muted">Nessun indirizzo associato.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Contatti</span>
                    <a href="{{ route('contacts.create', ['subject_id' => $subject->id]) }}" class="btn btn-sm btn-outline-primary">Aggiungi</a>
                </div>
                <div class="card-body">
                    @forelse($subject->contacts as $contact)
                        <div class="mb-2 d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <div class="fw-semibold">{{ trim(($contact->first_name ?? '') . ' ' . ($contact->last_name ?? '')) ?: 'Contatto' }}</div>
                                <div class="text-muted small">{{ $contact->email ?: '-' }} · {{ $contact->phone ?: ($contact->mobile ?: '-') }}</div>
                            </div>
                            <div class="d-flex gap-1">
                                <a href="{{ route('contacts.edit', $contact) }}" class="btn btn-sm btn-outline-warning">Modifica</a>
                                <form action="{{ route('contacts.destroy', $contact) }}" method="POST" onsubmit="return confirm('Eliminare il contatto selezionato?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Elimina</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <div class="text-muted">Nessun contatto associato.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @if($subject->is_supplier)
        <div class="card shadow-sm mt-3">
            <div class="card-header">Ultime fatture passive</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Data</th>
                            <th>Totale</th>
                            <th>Stato</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($lastReceivedInvoices as $invoice)
                            <tr>
                                <td><a href="{{ route('passive-invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a></td>
                                <td>{{ optional($invoice->invoice_date)->format('d/m/Y') }}</td>
                                <td>{{ number_format((float) $invoice->total, 2, ',', '.') }}</td>
                                <td>{{ $invoice->status }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">Nessuna fattura passiva.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
