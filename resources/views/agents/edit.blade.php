@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h3 class="mb-0">Modifica agente</h3>
        <a href="{{ route('agents.index') }}" class="btn btn-outline-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('agents.update', $agent) }}">
                @csrf
                @method('PUT')
                @include('agents._form')

                <div class="mt-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Salva</button>
                </div>
            </form>

            <hr class="my-4">

            <form method="POST" action="{{ route('agents.send_password_reset', $agent) }}" onsubmit="return confirm('Inviare una mail di reset password a questo agente?')">
                @csrf
                <button type="submit" class="btn btn-outline-primary">Invia reset password</button>
            </form>
        </div>
    </div>
</div>
@endsection
