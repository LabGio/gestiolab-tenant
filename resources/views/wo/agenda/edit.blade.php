@extends('wo.layouts.app')

@section('content')
<div class="wo-page-intro mb-4">
    <div class="d-flex justify-content-between align-items-center gap-3">
        <div>
            <div class="wo-kicker mb-2">Aggiorna impegno</div>
            <h1 class="h3 mb-0">Impegno #{{ $agendaItem->id }}</h1>
        </div>
        <a href="{{ route('wo.agenda.index') }}" class="btn btn-outline-secondary">Torna alla lista</a>
    </div>
</div>

<div class="wo-card">
    <div class="card-body">
        <form method="POST" action="{{ route('wo.agenda.update', $agendaItem) }}">
            @csrf
            @method('PUT')
            @include('agenda_items._form')
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Aggiorna</button>
                <a href="{{ route('wo.agenda.index') }}" class="btn btn-outline-secondary">Annulla</a>
            </div>
        </form>
    </div>
</div>
@endsection
