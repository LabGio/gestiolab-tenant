@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Cliente</h1>
    <form action="{{ route('customers.update', $customer) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="form-group">
            <label for="name">Nome</label>
            <input type="text" class="form-control" id="name" name="name" value="{{ $customer->name }}" required>
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email" value="{{ $customer->email }}" required>
        </div>
        <div class="form-group">
            <label for="phone">Telefono</label>
            <input type="text" class="form-control" id="phone" name="phone" value="{{ $customer->phone }}">
        </div>
        <div class="form-group">
            <label for="address">Indirizzo</label>
            <textarea class="form-control" id="address" name="address">{{ $customer->address }}</textarea>
        </div>
        <button type="submit" class="btn btn-primary">Aggiorna</button>
        <a href="{{ route('customers.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection