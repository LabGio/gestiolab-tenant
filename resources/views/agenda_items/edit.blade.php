@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Modifica impegno #{{ $agendaItem->id }}</h1>
            <div class="text-muted">Aggiorna dati, stato e destinatari del reminder.</div>
        </div>
        <a href="{{ route('agenda-items.index') }}" class="btn btn-outline-secondary">Torna alla lista</a>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body">
            <form method="POST" action="{{ route('agenda-items.update', $agendaItem) }}">
                @csrf
                @method('PUT')
                @include('agenda_items._form')

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Aggiorna impegno</button>
                    <a href="{{ route('agenda-items.index') }}" class="btn btn-outline-secondary">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
