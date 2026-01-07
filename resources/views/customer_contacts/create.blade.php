@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Aggiungi Contatto</h1>
    <form action="{{ route('customer_contacts.store') }}" method="POST">
        @csrf
        <div class="form-group">
            <label for="customer_id">Cliente</label>
            @if(isset($customers))
                <select name="customer_id" id="customer_id" class="form-select" required>
                    @foreach($customers as $cust)
                        <option value="{{ $cust->id }}" {{ request('customer_id') == $cust->id ? 'selected' : '' }}>{{ $cust->company_name }} ({{ $cust->customer_code }})</option>
                    @endforeach
                </select>
            @else
                <input type="number" class="form-control" id="customer_id" name="customer_id" value="{{ request('customer_id') }}" required>
            @endif
        </div>
        <div class="form-group">
            <label for="first_name">Nome</label>
            <input type="text" class="form-control" id="first_name" name="first_name" required>
        </div>
        <div class="form-group">
            <label for="last_name">Cognome</label>
            <input type="text" class="form-control" id="last_name" name="last_name">
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email">
        </div>
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="{{ route('customer_contacts.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection
