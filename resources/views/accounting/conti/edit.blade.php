@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-pencil me-2"></i>Modifica conto</h1>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('accounting.piano-dei-conti.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Indietro
            </a>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('accounting.conti.update', $conto) }}">
                @csrf
                @method('PUT')

                @include('accounting.conti._form', ['conto' => $conto, 'parents' => $parents])

                <div class="mt-3 d-flex" style="gap: .5rem;">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Aggiorna</button>
                    <a href="{{ route('accounting.piano-dei-conti.index') }}" class="btn btn-outline-secondary">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
