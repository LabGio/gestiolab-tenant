@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Lavorazione</h1>

    <form method="POST" action="{{ route('processing-types.update', $processingType) }}" class="card card-body">
        @csrf
        @method('PUT')
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Nome</label>
                <input type="text" name="name" class="form-control" value="{{ old('name', $processingType->name) }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Codice</label>
                <input type="text" name="code" class="form-control" value="{{ old('code', $processingType->code) }}">
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" {{ old('is_active', $processingType->is_active) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">Attiva</label>
                </div>
            </div>
            <div class="col-md-12">
                <label class="form-label">Descrizione</label>
                <textarea name="description" class="form-control">{{ old('description', $processingType->description) }}</textarea>
            </div>
        </div>
        <div class="mt-3 d-flex gap-2">
            <button class="btn btn-primary">Aggiorna</button>
            <a href="{{ route('processing-types.index') }}" class="btn btn-secondary">Annulla</a>
        </div>
    </form>
</div>
@endsection
