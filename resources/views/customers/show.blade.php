@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $customerTypeLabels = [
            'COMPANY' => 'Azienda',
            'FREELANCE' => 'Libero Professionista',
            'PRIVATE' => 'Privato',
        ];

        $customerStatusLabels = [
            'ACTIVE' => 'Attivo',
            'INACTIVE' => 'Inattivo',
            'SUSPENDED' => 'Sospeso',
        ];

        $contactTypeLabels = [
            'PRIMARY' => 'Principale',
            'SECONDARY' => 'Secondario',
            'BILLING' => 'Fatturazione',
            'TECHNICAL' => 'Tecnico',
        ];
    @endphp
    <ul class="nav nav-tabs" id="customerTabs" role="tablist">
      <li class="nav-item" role="presentation">
                <button class="nav-link active" id="data-tab" data-bs-toggle="tab" data-bs-target="#data" type="button" role="tab" aria-controls="data" aria-selected="true">Dati Anagrafica</button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" id="addresses-tab" data-bs-toggle="tab" data-bs-target="#addresses" type="button" role="tab" aria-controls="addresses" aria-selected="false">Indirizzi</button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" id="contacts-tab" data-bs-toggle="tab" data-bs-target="#contacts" type="button" role="tab" aria-controls="contacts" aria-selected="false">Contatti</button>
      </li>
      @if(app(\App\Services\TenantFeatures::class)->enabled('assistance'))
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="subscriptions-tab" data-bs-toggle="tab" data-bs-target="#subscriptions" type="button" role="tab" aria-controls="subscriptions" aria-selected="false">Abbonamenti</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tickets-tab" data-bs-toggle="tab" data-bs-target="#tickets" type="button" role="tab" aria-controls="tickets" aria-selected="false">Ticket</button>
            </li>
      @endif
    </ul>

    <div class="tab-content mt-3" id="customerTabsContent">
      <div class="tab-pane fade show active" id="data" role="tabpanel" aria-labelledby="data-tab">
        <div class="card">
            <div class="card-body">
                <h5 class="card-title">{{ $customer->company_name }}</h5>
                <p class="card-text"><strong>Codice Anagrafica:</strong> {{ $customer->customer_code }}</p>
                <p class="card-text"><strong>Partita IVA:</strong> {{ $customer->vat_number }}</p>
                <p class="card-text"><strong>Codice Fiscale:</strong> {{ $customer->tax_code }}</p>
                <p class="card-text"><strong>Email:</strong> {{ $customer->email }}</p>
                <p class="card-text"><strong>Telefono:</strong> {{ $customer->phone }}</p>
                <p class="card-text"><strong>Tipo:</strong> {{ $customer->customer_type ? ($customerTypeLabels[$customer->customer_type] ?? $customer->customer_type) : '' }}</p>
                <p class="card-text"><strong>Stato:</strong> {{ $customer->status ? ($customerStatusLabels[$customer->status] ?? $customer->status) : '' }}</p>
                <p class="card-text"><strong>Modalità pagamento:</strong> {{ $customer->paymentMethod?->name ?? '-' }}</p>
                <p class="card-text"><strong>Fido:</strong> {{ $customer->credit_limit }}</p>
                <p class="card-text"><strong>Valuta:</strong> {{ $customer->currency_code }}</p>
                <p class="card-text"><strong>Note:</strong> {{ $customer->notes }}</p>
            </div>
        </div>
        <div class="mt-3">
            <a href="{{ route('customers.edit', $customer) }}" class="btn btn-warning">Modifica</a>
            <a href="{{ route('customers.index') }}" class="btn btn-secondary">Torna alla Lista</a>
        </div>
      </div>

      <div class="tab-pane fade" id="addresses" role="tabpanel" aria-labelledby="addresses-tab">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5>Indirizzi</h5>
            <a href="{{ route('addresses.create', ['subject_id' => $customer->id]) }}" class="btn btn-sm btn-primary">Aggiungi Indirizzo</a>
        </div>
        @if($customer->addresses->isEmpty())
            <p>Nessun indirizzo registrato.</p>
        @else
            <ul class="list-group">
                @foreach($customer->addresses as $addr)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ implode(', ', $addr->address_type_labels) }}</strong>
                            @if(!empty($addr->recipient_name))
                                — <span class="text-muted">{{ $addr->recipient_name }}</span>
                            @endif
                            — {{ $addr->street }} {{ $addr->street_number }} — {{ $addr->city }} ({{ $addr->zip_code }})
                        </div>
                        <div>
                            <a href="{{ route('addresses.show', $addr) }}" class="btn btn-sm btn-info">Visualizza</a>
                            <a href="{{ route('addresses.edit', $addr) }}" class="btn btn-sm btn-warning">Modifica</a>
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
            <p>Nessun contatto registrato.</p>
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
                            <a href="{{ route('contacts.show', $c) }}" class="btn btn-sm btn-info">Visualizza</a>
                            <a href="{{ route('contacts.edit', $c) }}" class="btn btn-sm btn-warning">Modifica</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
      </div>

          @if(app(\App\Services\TenantFeatures::class)->enabled('assistance'))
          <div class="tab-pane fade" id="subscriptions" role="tabpanel" aria-labelledby="subscriptions-tab">
                @php
                        $today = \Carbon\Carbon::today();
                        $assistanceSettings = \App\Models\TenantAssistanceSettings::current();
                        $expiringDays = (int) $assistanceSettings->expiring_days_threshold;
                        $expiringUntil = $today->copy()->addDays($expiringDays);
                        $lowThreshold = (int) $assistanceSettings->remaining_minutes_low_threshold;
                @endphp
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5>Abbonamenti</h5>
            <a href="{{ route('customer-subscriptions.create', ['customer_id' => $customer->id]) }}" class="btn btn-sm btn-primary">Nuovo Abbonamento</a>
        </div>
        @if(($customerSubscriptions ?? collect())->isEmpty())
            <p>Nessun abbonamento registrato.</p>
        @else
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Piano</th>
                        <th>Periodo</th>
                        <th class="text-end">Ore</th>
                        <th class="text-end">Residuo (min)</th>
                        <th class="text-end">Differiti (min)</th>
                        <th>Stato</th>
                        <th class="text-end">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($customerSubscriptions as $cs)
                        <tr>
                            <td>{{ $cs->id }}</td>
                            <td>{{ $cs->subscription?->name }}</td>
                            <td>{{ $cs->start_date?->format('d/m/Y') }} - {{ $cs->end_date?->format('d/m/Y') }}</td>
                            <td class="text-end">{{ $cs->monthly_hours }}</td>
                            <td class="text-end">{{ $cs->remaining_minutes }}</td>
                            <td class="text-end">{{ $cs->deferred_minutes ?? 0 }}</td>
                            @php
                                $statusLabel = ['active' => 'Attivo', 'suspended' => 'Sospeso', 'expired' => 'Scaduto'][$cs->status] ?? $cs->status;

                                $remaining = (int) ($cs->remaining_minutes ?? 0);
                                $isExpiredByDate = $cs->end_date ? $cs->end_date->lt($today) : false;
                                $isDepleted = $remaining <= 0;
                                $isLow = !$isDepleted && $lowThreshold > 0 && $remaining <= $lowThreshold;
                                $isExpiring = !$isExpiredByDate && $cs->end_date ? $cs->end_date->between($today, $expiringUntil, true) : false;
                            @endphp
                            <td>
                                <span class="badge bg-{{ $cs->status === 'active' ? 'success' : ($cs->status === 'suspended' ? 'warning' : 'secondary') }}">{{ $statusLabel }}</span>
                                @if($cs->status === 'active')
                                    @if($isDepleted)
                                        <span class="badge bg-danger ms-1">Ore finite</span>
                                    @elseif($isLow)
                                        <span class="badge bg-warning text-dark ms-1">Minuti bassi</span>
                                    @endif
                                    @if($isExpiring)
                                        <span class="badge bg-info text-dark ms-1">In scadenza</span>
                                    @endif
                                @endif
                            </td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('customer-subscriptions.show', $cs) }}">Apri</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
      </div>

      <div class="tab-pane fade" id="tickets" role="tabpanel" aria-labelledby="tickets-tab">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5>Ticket</h5>
            <a href="{{ route('tickets.create', ['customer_id' => $customer->id]) }}" class="btn btn-sm btn-primary">Nuovo Ticket</a>
        </div>
        @if(($tickets ?? collect())->isEmpty())
            <p>Nessun ticket registrato.</p>
        @else
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Richiesta</th>
                        <th>Stato</th>
                        <th class="text-end">Lavorati (min)</th>
                        <th class="text-end">Extra (min)</th>
                        <th class="text-end">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($tickets as $t)
                        <tr>
                            <td>{{ $t->id }}</td>
                            <td>
                                <div>{{ $t->title }}</div>
                                <div class="mt-1">
                                    @if($t->customer_subscription_id)
                                        <span class="badge bg-primary">In abbonamento</span>
                                        @if($t->subscription?->subscription?->name)
                                            <span class="badge bg-light text-dark">{{ $t->subscription->subscription->name }}</span>
                                        @endif
                                    @else
                                        <span class="badge bg-dark">A consumo</span>
                                    @endif

                                    @if((int)($t->extra_minutes ?? 0) > 0)
                                        <span class="badge bg-danger">Extra</span>
                                    @endif
                                    @if((int)($t->deferred_minutes_total ?? 0) > 0)
                                        <span class="badge bg-warning text-dark">Differiti</span>
                                    @endif
                                    @if($t->workOrder)
                                        <span class="badge bg-info text-dark">WorkOrder</span>
                                    @endif
                                </div>
                            </td>
                            <td>{{ $t->status }}</td>
                            <td class="text-end">{{ $t->worked_minutes }}</td>
                            <td class="text-end">{{ $t->extra_minutes }}</td>
                            <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('tickets.show', $t) }}">Apri</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
      </div>
            @endif
    </div>
</div>
@endsection
