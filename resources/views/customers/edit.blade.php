@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $contactTypeLabels = [
            'PRIMARY' => 'Principale',
            'SECONDARY' => 'Secondario',
            'BILLING' => 'Fatturazione',
            'TECHNICAL' => 'Tecnico',
        ];
    @endphp
    <ul class="nav nav-tabs" id="customerTabs" role="tablist">
      <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="edit-tab" data-bs-toggle="tab" data-bs-target="#edit" type="button" role="tab" aria-controls="edit" aria-selected="true">Dati Anagrafica</button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" id="addresses-tab" data-bs-toggle="tab" data-bs-target="#addresses" type="button" role="tab" aria-controls="addresses" aria-selected="false">Indirizzi</button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" id="contacts-tab" data-bs-toggle="tab" data-bs-target="#contacts" type="button" role="tab" aria-controls="contacts" aria-selected="false">Contatti</button>
      </li>
    </ul>

    <div class="tab-content mt-3" id="customerTabsContent">
      <div class="tab-pane fade show active" id="edit" role="tabpanel" aria-labelledby="edit-tab">
                <h1>Dati Anagrafica</h1>
        <form action="{{ route('customers.update', $customer) }}" method="POST">
            @csrf
            @method('PUT')
            <div class="form-group">
                                <label for="customer_code">Codice Anagrafica</label>
                <input type="text" class="form-control" id="customer_code" name="customer_code" value="{{ $customer->customer_code }}" required>
            </div>
            <div class="form-group">
                <label for="company_name">Ragione Sociale</label>
                <input type="text" class="form-control" id="company_name" name="company_name" value="{{ $customer->company_name }}" required>
            </div>
            <div class="form-group">
                <label for="vat_number">Partita IVA</label>
                <input type="text" class="form-control" id="vat_number" name="vat_number" value="{{ $customer->vat_number }}">
                <div class="invalid-feedback"></div>
            </div>
            <div class="form-group">
                <label for="tax_code">Codice Fiscale</label>
                <input type="text" class="form-control" id="tax_code" name="tax_code" value="{{ $customer->tax_code }}">
                <div class="invalid-feedback"></div>
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" class="form-control" id="email" name="email" value="{{ $customer->email }}" required>
            </div>
            <div class="form-group">
                <label for="phone">Telefono</label>
                <input type="text" class="form-control" id="phone" name="phone" value="{{ $customer->phone }}">
            </div>
            <div class="form-group">
                <label for="customer_type">Tipo Anagrafica</label>
                <select name="customer_type" id="customer_type" class="form-select">
                    <option value="COMPANY" {{ $customer->customer_type == 'COMPANY' ? 'selected' : '' }}>Azienda</option>
                    <option value="FREELANCE" {{ $customer->customer_type == 'FREELANCE' ? 'selected' : '' }}>Libero Professionista</option>
                    <option value="PRIVATE" {{ $customer->customer_type == 'PRIVATE' ? 'selected' : '' }}>Privato</option>
                </select>
            </div>
            <div class="form-group">
                <label for="status">Stato</label>
                <select name="status" id="status" class="form-select">
                    <option value="ACTIVE" {{ $customer->status == 'ACTIVE' ? 'selected' : '' }}>Attivo</option>
                    <option value="INACTIVE" {{ $customer->status == 'INACTIVE' ? 'selected' : '' }}>Inattivo</option>
                    <option value="SUSPENDED" {{ $customer->status == 'SUSPENDED' ? 'selected' : '' }}>Sospeso</option>
                </select>
            </div>
            @if(app(\App\Services\TenantFeatures::class)->enabled('third_party'))
            <div class="form-check mb-3 mt-2">
                <input class="form-check-input" type="checkbox" value="1" id="is_third_party_principal" name="is_third_party_principal" {{ old('is_third_party_principal', $customer->is_third_party_principal) ? 'checked' : '' }}>
                <label class="form-check-label" for="is_third_party_principal">
                    Anagrafica abilitata come committente conto terzi
                </label>
            </div>
            @endif
            <div class="form-group">
                <label for="payment_method_id">Modalità di pagamento predefinita</label>
                <select class="form-select" id="payment_method_id" name="payment_method_id">
                    <option value="">-- Nessuna modalità selezionata --</option>
                    @foreach(($paymentMethods ?? collect()) as $paymentMethod)
                        <option value="{{ $paymentMethod->id }}" {{ (string) old('payment_method_id', $customer->payment_method_id) === (string) $paymentMethod->id ? 'selected' : '' }}>{{ $paymentMethod->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="credit_limit">Fido</label>
                <input type="number" step="0.01" class="form-control" id="credit_limit" name="credit_limit" value="{{ $customer->credit_limit ?? '0.00' }}">
            </div>
            <div class="form-group">
                <label for="currency_code">Valuta</label>
                <input type="text" class="form-control" id="currency_code" name="currency_code" value="{{ $customer->currency_code ?? 'EUR' }}">
            </div>
            <div class="form-group">
                <label for="notes">Note</label>
                <textarea class="form-control" id="notes" name="notes">{{ $customer->notes }}</textarea>
            </div>
            <button type="submit" class="btn btn-primary">Aggiorna</button>
            <a href="{{ route('customers.index') }}" class="btn btn-secondary">Annulla</a>
        </form>
      </div>
      <div class="tab-pane fade" id="addresses" role="tabpanel" aria-labelledby="addresses-tab">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5>Indirizzi</h5>
            <a href="{{ route('addresses.create', ['subject_id' => $customer->id]) }}" class="btn btn-sm btn-primary">Aggiungi Indirizzo</a>
        </div>
        @if($customer->addresses->isEmpty())
            <p>Nessun indirizzo.</p>
        @else
            <ul class="list-group">
                @foreach($customer->addresses as $addr)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ implode(', ', $addr->address_type_labels) }}</strong>
                            @if(!empty($addr->recipient_name))
                                — <span class="text-muted">{{ $addr->recipient_name }}</span>
                            @endif
                            &nbsp;&nbsp;&nbsp;{{ $addr->street }} {{ $addr->street_number }} — {{ $addr->zip_code }} {{ $addr->city }} ({{ $addr->province  }})
                        </div>
                        <div>
                            <a href="{{ route('addresses.edit', $addr) }}" class="btn btn-sm btn-warning">Modifica</a>
                            <form action="{{ route('addresses.destroy', $addr) }}" method="POST" style="display:inline;">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-danger" onclick="return confirm('Eliminare indirizzo?')">Elimina</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
      </div>
      <div class="tab-pane fade" id="contacts" role="tabpanel" aria-labelledby="contacts-tab">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5>Contatti</h5>
                        <a href="{{ route('contacts.create', ['subject_id' => $customer->id]) }}" class="btn btn-sm btn-primary">Aggiungi Contatto</a>
        </div>
        @if($customer->contacts->isEmpty())
            <p>Nessun contatto.</p>
        @else
            <ul class="list-group">
                @foreach($customer->contacts as $c)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ $c->first_name }} {{ $c->last_name }}</strong>
                            — {{ $c->position }}
                            — {{ $c->email }}
                            @if($c->phone)
                                — Tel: {{ $c->phone }}
                            @endif
                            @if($c->mobile)
                                — Cell: {{ $c->mobile }}
                            @endif
                            — {{ $c->contact_type ? ($contactTypeLabels[$c->contact_type] ?? $c->contact_type) : '' }}
                            @if($c->is_default)
                                — <span class="badge bg-success">Predefinito</span>
                            @endif
                        </div>
                        <div>
                            <a href="{{ route('contacts.edit', $c) }}" class="btn btn-sm btn-warning">Modifica</a>
                            <form action="{{ route('contacts.destroy', $c) }}" method="POST" style="display:inline;">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-danger" onclick="return confirm('Eliminare contatto?')">Elimina</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
      </div>
    </div>
</div>

@include('partials.it_taxid_validation')
@endsection
