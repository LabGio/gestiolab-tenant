@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Dettagli Cliente</h1>
    <div class="card">
        <div class="card-body">
            <h5 class="card-title">{{ $customer->name }}</h5>
            <p class="card-text"><strong>Email:</strong> {{ $customer->email }}</p>
            <p class="card-text"><strong>Telefono:</strong> {{ $customer->phone }}</p>
            <p class="card-text"><strong>Indirizzo:</strong> {{ $customer->address }}</p>
        </div>
    </div>
    <a href="{{ route('customers.edit', $customer) }}" class="btn btn-warning mt-3">Modifica</a>
    <a href="{{ route('customers.index') }}" class="btn btn-secondary mt-3">Torna alla Lista</a>
</div>
@endsection