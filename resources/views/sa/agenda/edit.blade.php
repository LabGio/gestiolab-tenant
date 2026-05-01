@extends('sa.layouts.app')

@section('content')
<section class="sa-hero mb-4">
    <div class="d-flex justify-content-between align-items-center gap-3">
        <div>
            <div class="text-uppercase small text-muted fw-semibold">Aggiorna impegno</div>
            <h1 class="h3 mb-1">Impegno #{{ $agendaItem->id }}</h1>
        </div>
        <a href="{{ route('sa.agenda.index') }}" class="btn btn-outline-secondary">Torna alla lista</a>
    </div>
</section>

<div class="card sa-card">
    <div class="card-body">
        <form method="POST" action="{{ route('sa.agenda.update', $agendaItem) }}">
            @csrf
            @method('PUT')
            @include('agenda_items._form')
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Aggiorna</button>
                <a href="{{ route('sa.agenda.index') }}" class="btn btn-outline-secondary">Annulla</a>
            </div>
        </form>
    </div>
</div>
@endsection
