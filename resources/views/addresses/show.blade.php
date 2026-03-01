@extends('layouts.app')

@section('content')
<div class="container">
    @php
        $addressTypeLabels = [
            'BILLING' => 'Fatturazione',
            'SHIPPING' => 'Spedizione',
            'LEGAL' => 'Legale',
            'OPERATIVE' => 'Operativa',
        ];
    @endphp
    <h1>Dettaglio Indirizzo</h1>
    <div class="card">
        <div class="card-body">
            <p><strong>Anagrafica:</strong> {{ optional($address->subject)->company_name ?? $address->subject_id }}</p>
            <p><strong>Tipo:</strong> {{ $address->address_type ? ($addressTypeLabels[$address->address_type] ?? $address->address_type) : '' }}</p>
            <p><strong>Destinatario:</strong> {{ $address->recipient_name ?: '-' }}</p>
            <p><strong>Via:</strong> {{ $address->street }} {{ $address->street_number }}</p>
            <p><strong>CAP:</strong> {{ $address->zip_code }}</p>
            <p><strong>Città:</strong> {{ $address->city }}</p>
            <p><strong>Provincia:</strong> {{ $address->province }}</p>
            <p><strong>Paese:</strong> {{ $address->country_code }}</p>
            <p><strong>Note:</strong> {{ $address->notes }}</p>
        </div>
    </div>
    <a href="{{ $address->subject ? route('subjects.show', $address->subject) : route('subjects.index') }}" class="btn btn-secondary mt-3">Torna alla scheda anagrafica</a>
</div>
@endsection
