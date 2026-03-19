@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="mb-0">Modifica modalità di pagamento</h1>
        <a href="{{ route('payment-methods.index') }}" class="btn btn-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('payment-methods.update', $paymentMethod) }}">
                @csrf
                @method('PUT')
                @include('payment-methods._form')

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Aggiorna</button>
                    <a href="{{ route('payment-methods.index') }}" class="btn btn-outline-secondary">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
