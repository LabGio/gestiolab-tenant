@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica team</h1>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('work-teams.update', $workTeam) }}">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label class="form-label">Nome</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name', $workTeam->name) }}" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Descrizione</label>
                    <textarea name="description" class="form-control" rows="3">{{ old('description', $workTeam->description) }}</textarea>
                </div>

                <div class="form-check mb-3">
                    <input type="hidden" name="is_active" value="0">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" {{ old('is_active', $workTeam->is_active) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">Attivo</label>
                </div>

                @php
                    $selected = collect(old('worker_ids', $workTeam->workers->pluck('id')->all()));
                @endphp
                <div class="mb-3">
                    <label class="form-label">Operai</label>
                    <select name="worker_ids[]" class="form-select" multiple size="8">
                        @foreach($workers as $w)
                            <option value="{{ $w->id }}" {{ $selected->contains($w->id) ? 'selected' : '' }}>
                                {{ $w->name }} ({{ $w->email }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Salva</button>
                    <a href="{{ route('work-teams.index') }}" class="btn btn-secondary">Annulla</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
