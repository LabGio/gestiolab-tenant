@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h3 class="mb-0">Nuova pratica agente</h3>
        <a href="{{ route('sales-cases.index') }}" class="btn btn-outline-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('sales-cases.store') }}">
                @csrf
                @include('sales_cases._form')
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary">Crea pratica</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
