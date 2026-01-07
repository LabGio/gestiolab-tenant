@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Contatto</h1>
    <form action="{{ route('customer_contacts.update', $contact) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="form-group">
            <label for="first_name">Nome</label>
            <input type="text" class="form-control" id="first_name" name="first_name" value="{{ $contact->first_name }}" required>
        </div>
        <div class="form-group">
            <label for="last_name">Cognome</label>
            <input type="text" class="form-control" id="last_name" name="last_name" value="{{ $contact->last_name }}">
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email" value="{{ $contact->email }}">
        </div>
        <button type="submit" class="btn btn-primary">Aggiorna</button>
        <a href="{{ route('customer_contacts.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection
