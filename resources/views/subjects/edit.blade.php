@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="mb-0">Modifica anagrafica</h1>
        <a href="{{ route('subjects.show', $subject) }}" class="btn btn-outline-secondary">Torna alla scheda</a>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('subjects.update', $subject) }}">
                @csrf
                @method('PUT')
                @include('subjects._form')
                <div class="mt-3 d-flex gap-2">
                    <button class="btn btn-primary" type="submit">Salva modifiche</button>
                    <a href="{{ route('subjects.show', $subject) }}" class="btn btn-outline-secondary">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
