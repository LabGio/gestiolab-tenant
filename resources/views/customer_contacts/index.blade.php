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
    <h1>Contatti Cliente</h1>
    <a href="{{ route('customer_contacts.create') }}" class="btn btn-primary">Aggiungi Contatto</a>
    <table class="table mt-3">
        <thead>
            <tr>
                <th>ID</th>
                <th>Cliente</th>
                <th>Tipo</th>
                <th>Nome</th>
                <th>Email</th>
                <th>Telefono</th>
                <th>Predefinito</th>
                <th>Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($contacts as $contact)
            <tr>
                <td>{{ $contact->contact_id }}</td>
                <td>{{ optional($contact->customer)->company_name ?? $contact->customer_id }}</td>
                <td>{{ $contact->contact_type ? ($contactTypeLabels[$contact->contact_type] ?? $contact->contact_type) : '' }}</td>
                <td>{{ $contact->first_name }} {{ $contact->last_name }}</td>
                <td>{{ $contact->email }}</td>
                <td>{{ $contact->phone }}</td>
                <td>{{ $contact->is_default ? 'Sì' : 'No' }}</td>
                <td>
                    <a href="{{ route('customer_contacts.show', $contact) }}" class="btn btn-info btn-sm">Visualizza</a>
                    <a href="{{ route('customer_contacts.edit', $contact) }}" class="btn btn-warning btn-sm">Modifica</a>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <div class="d-flex justify-content-center">{{ $contacts->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
