@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h3 class="mb-0">Nuovo agente</h3>
        <a href="{{ route('agents.index') }}" class="btn btn-outline-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="alert alert-info">La password non viene impostata manualmente: dopo la creazione verra inviata un'email di reset all'agente.</div>
            <form method="POST" action="{{ route('agents.store') }}">
                @csrf
                @include('agents._form')

                <div class="mt-3">
                    <button type="submit" class="btn btn-primary">Crea</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
