@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica operaio</h1>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('workers.update', $worker) }}">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label class="form-label">Nome</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $worker->name) }}" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email', $worker->email) }}" required>
                </div>

                <div class="mb-3">
                    <div class="form-text">Per cambiare password invia un link di reset all'operaio.</div>
                </div>

                <div class="form-check mb-3">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" {{ old('is_active', $worker->is_active) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">Attivo</label>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Salva</button>
                    <a href="{{ route('workers.index') }}" class="btn btn-secondary">Annulla</a>
                </div>
            </form>

            <hr>

            <form method="POST" action="{{ route('workers.send_password_reset', $worker) }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary">Invia link reset password</button>
            </form>
        </div>
    </div>
</div>
@endsection
