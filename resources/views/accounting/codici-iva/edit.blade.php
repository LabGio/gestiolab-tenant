@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-pencil me-2"></i>Modifica codice IVA</h1>
        <a href="{{ route('accounting.codici-iva.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Indietro
        </a>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('accounting.codici-iva.update', $codiceIva) }}">
                @csrf
                @method('PUT')
                @include('accounting.codici-iva._form', ['codiceIva' => $codiceIva])

                <div class="mt-3 d-flex" style="gap: .5rem;">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Aggiorna</button>
                    <a href="{{ route('accounting.codici-iva.index') }}" class="btn btn-outline-secondary">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
