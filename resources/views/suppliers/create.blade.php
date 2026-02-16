@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-truck me-2"></i>Nuovo Fornitore</h1>
        <a href="{{ route('suppliers.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Indietro
        </a>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('suppliers.store') }}">
                @csrf

                @include('suppliers._form', ['supplier' => null])

                <div class="mt-3 d-flex" style="gap: .5rem;">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check2"></i> Salva
                    </button>
                    <a href="{{ route('suppliers.index') }}" class="btn btn-outline-secondary">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
