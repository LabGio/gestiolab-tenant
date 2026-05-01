@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Nuovo impegno</h1>
            <div class="text-muted">Configura visibilita, reminder e canali di notifica.</div>
        </div>
        <a href="{{ route('agenda-items.index') }}" class="btn btn-outline-secondary">Torna alla lista</a>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body">
            <form method="POST" action="{{ route('agenda-items.store') }}">
                @csrf
                @include('agenda_items._form')

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Salva impegno</button>
                    <a href="{{ route('agenda-items.index') }}" class="btn btn-outline-secondary">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
