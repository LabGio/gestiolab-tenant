@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuovo team</h1>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('work-teams.store') }}">
                @csrf

                <div class="mb-3">
                    <label class="form-label">Nome</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Descrizione</label>
                    <textarea name="description" class="form-control" rows="3">{{ old('description') }}</textarea>
                </div>

                <div class="form-check mb-3">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" {{ old('is_active', 1) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">Attivo</label>
                </div>

                <div class="mb-3">
                    <label class="form-label">Operai</label>
                    <select name="worker_ids[]" class="form-select" multiple size="8">
                        @foreach($workers as $w)
                            <option value="{{ $w->id }}" {{ collect(old('worker_ids', []))->contains($w->id) ? 'selected' : '' }}>
                                {{ $w->name }} ({{ $w->email }})
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">Seleziona uno o più operai per il team.</div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Crea</button>
                    <a href="{{ route('work-teams.index') }}" class="btn btn-secondary">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
