@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Aggiungi Contatto</h1>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('customer_contacts.store') }}" method="POST">
        @csrf
        <div class="mb-3">
            <label for="customer_id">Cliente</label>
            @if(isset($customers))
                <select name="customer_id" id="customer_id" class="form-select" required>
                    @foreach($customers as $cust)
                        <option value="{{ $cust->id }}" {{ (string)old('customer_id', request('customer_id')) === (string)$cust->id ? 'selected' : '' }}>{{ $cust->company_name }} ({{ $cust->customer_code }})</option>
                    @endforeach
                </select>
            @else
                <input type="number" class="form-control" id="customer_id" name="customer_id" value="{{ old('customer_id', request('customer_id')) }}" required>
            @endif
        </div>

        <div class="mb-3">
            <label for="contact_type">Tipo contatto</label>
            <select name="contact_type" id="contact_type" class="form-select">
                @php($ct = old('contact_type', 'PRIMARY'))
                <option value="PRIMARY" {{ $ct === 'PRIMARY' ? 'selected' : '' }}>Principale</option>
                <option value="SECONDARY" {{ $ct === 'SECONDARY' ? 'selected' : '' }}>Secondario</option>
                <option value="BILLING" {{ $ct === 'BILLING' ? 'selected' : '' }}>Fatturazione</option>
                <option value="TECHNICAL" {{ $ct === 'TECHNICAL' ? 'selected' : '' }}>Tecnico</option>
            </select>
        </div>

        <div class="mb-3">
            <label for="first_name">Nome</label>
            <input type="text" class="form-control" id="first_name" name="first_name" value="{{ old('first_name') }}" required>
        </div>

        <div class="mb-3">
            <label for="last_name">Cognome</label>
            <input type="text" class="form-control" id="last_name" name="last_name" value="{{ old('last_name') }}">
        </div>

        <div class="mb-3">
            <label for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}">
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="phone">Telefono</label>
                <input type="text" class="form-control" id="phone" name="phone" value="{{ old('phone') }}">
            </div>
            <div class="col-md-6 mb-3">
                <label for="mobile">Cellulare</label>
                <input type="text" class="form-control" id="mobile" name="mobile" value="{{ old('mobile') }}">
            </div>
        </div>

        <div class="mb-3">
            <label for="position">Ruolo / Posizione</label>
            <input type="text" class="form-control" id="position" name="position" value="{{ old('position') }}">
        </div>

        <div class="form-check mb-3">
            <input type="hidden" name="is_default" value="0">
            <input class="form-check-input" type="checkbox" id="is_default" name="is_default" value="1" {{ old('is_default') ? 'checked' : '' }}>
            <label class="form-check-label" for="is_default">Contatto predefinito</label>
        </div>

        <div class="mb-3">
            <label for="notes">Note</label>
            <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes') }}</textarea>
        </div>

        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="{{ route('customer_contacts.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection
