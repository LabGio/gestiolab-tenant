@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Contatti Cliente</h1>
    <a href="{{ route('customer_contacts.create') }}" class="btn btn-primary">Aggiungi Contatto</a>
    <table class="table mt-3">
        <thead>
            <tr>
                <th>ID</th>
                <th>Cliente</th>
                <th>Nome</th>
                <th>Email</th>
                <th>Telefono</th>
                <th>Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($contacts as $contact)
            <tr>
                <td>{{ $contact->contact_id }}</td>
                <td>{{ optional($contact->customer)->company_name ?? $contact->customer_id }}</td>
                <td>{{ $contact->first_name }} {{ $contact->last_name }}</td>
                <td>{{ $contact->email }}</td>
                <td>{{ $contact->phone }}</td>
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
