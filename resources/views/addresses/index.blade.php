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
    <h1>Indirizzi</h1>
    <a href="{{ route('addresses.create') }}" class="btn btn-primary">Aggiungi Indirizzo</a>
    <table class="table mt-3">
        <thead>
            <tr>
                <th>ID</th>
                <th>Cliente</th>
                <th>Tipo</th>
                <th>Destinatario</th>
                <th>Via</th>
                <th>Città</th>
                <th>Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($addresses as $address)
            <tr>
                <td>{{ $address->address_id }}</td>
                <td>{{ optional($address->customer)->company_name ?? $address->customer_id }}</td>
                <td>{{ $address->address_type ? ($addressTypeLabels[$address->address_type] ?? $address->address_type) : '' }}</td>
                <td>{{ $address->recipient_name ?: '-' }}</td>
                <td>{{ $address->street }} {{ $address->street_number }}</td>
                <td>
                    {{ $address->city }}
                    @if(!empty($address->province))
                        ({{ $address->province }})
                    @endif
                </td>
                <td>
                    <a href="{{ route('addresses.show', $address) }}" class="btn btn-info btn-sm">Visualizza</a>
                    <a href="{{ route('addresses.edit', $address) }}" class="btn btn-warning btn-sm">Modifica</a>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <div class="d-flex justify-content-center">{{ $addresses->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
