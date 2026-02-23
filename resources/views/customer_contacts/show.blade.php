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
    <h1>Dettaglio Contatto</h1>
    <div class="card">
        <div class="card-body">
            <p><strong>Cliente:</strong> {{ optional($contact->customer)->company_name ?? $contact->customer_id }}</p>
            <p><strong>Tipo contatto:</strong> {{ $contact->contact_type ? ($contactTypeLabels[$contact->contact_type] ?? $contact->contact_type) : '' }}</p>
            <p><strong>Nome:</strong> {{ $contact->first_name }} {{ $contact->last_name }}</p>
            <p><strong>Email:</strong> {{ $contact->email }}</p>
            <p><strong>Telefono:</strong> {{ $contact->phone }}</p>
            <p><strong>Cellulare:</strong> {{ $contact->mobile }}</p>
            <p><strong>Ruolo:</strong> {{ $contact->position }}</p>
            <p><strong>Predefinito:</strong> {{ $contact->is_default ? 'Sì' : 'No' }}</p>
            <p><strong>Note:</strong> {{ $contact->notes }}</p>
        </div>
    </div>
    <a href="{{ route('customer_contacts.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
</div>
@endsection
