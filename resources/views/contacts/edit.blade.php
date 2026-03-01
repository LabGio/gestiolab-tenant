@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Contatto</h1>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('contacts.update', $contact) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label for="subject_id">Anagrafica</label>
            <input type="hidden" id="subject_id" name="subject_id" value="{{ old('subject_id', $contact->subject_id) }}">
            <div class="form-control d-flex justify-content-between align-items-center" style="min-height: 42px;">
                <div>
                    <strong>{{ $contact->subject->company_name ?? ('ID ' . $contact->subject_id) }}</strong>
                    @if(!empty($contact->subject?->customer_code))
                        <span class="text-muted">({{ $contact->subject->customer_code }})</span>
                    @endif
                </div>
                <div class="d-flex align-items-center gap-2">
                    @if($contact->subject?->is_customer)
                        <span class="badge bg-primary">Cliente</span>
                    @endif
                    @if($contact->subject?->is_supplier)
                        <span class="badge bg-warning text-dark">Fornitore</span>
                    @endif
                    @if($contact->subject)
                        <a href="{{ route('subjects.show', $contact->subject) }}" class="btn btn-sm btn-outline-secondary">Apri anagrafica</a>
                    @endif
                </div>
            </div>
        </div>

        <div class="mb-3">
            <label for="contact_type">Tipo contatto</label>
            @php($ct = old('contact_type', $contact->contact_type))
            <select name="contact_type" id="contact_type" class="form-select">
                <option value="PRIMARY" {{ $ct === 'PRIMARY' ? 'selected' : '' }}>Principale</option>
                <option value="SECONDARY" {{ $ct === 'SECONDARY' ? 'selected' : '' }}>Secondario</option>
                <option value="BILLING" {{ $ct === 'BILLING' ? 'selected' : '' }}>Fatturazione</option>
                <option value="TECHNICAL" {{ $ct === 'TECHNICAL' ? 'selected' : '' }}>Tecnico</option>
            </select>
        </div>

        <div class="mb-3">
            <label for="first_name">Nome</label>
            <input type="text" class="form-control" id="first_name" name="first_name" value="{{ old('first_name', $contact->first_name) }}" required>
        </div>

        <div class="mb-3">
            <label for="last_name">Cognome</label>
            <input type="text" class="form-control" id="last_name" name="last_name" value="{{ old('last_name', $contact->last_name) }}">
        </div>

        <div class="mb-3">
            <label for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email" value="{{ old('email', $contact->email) }}">
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="phone">Telefono</label>
                <input type="text" class="form-control" id="phone" name="phone" value="{{ old('phone', $contact->phone) }}">
            </div>
            <div class="col-md-6 mb-3">
                <label for="mobile">Cellulare</label>
                <input type="text" class="form-control" id="mobile" name="mobile" value="{{ old('mobile', $contact->mobile) }}">
            </div>
        </div>

        <div class="mb-3">
            <label for="position">Ruolo / Posizione</label>
            <input type="text" class="form-control" id="position" name="position" value="{{ old('position', $contact->position) }}">
        </div>

        <div class="form-check mb-3">
            <input type="hidden" name="is_default" value="0">
            <input class="form-check-input" type="checkbox" id="is_default" name="is_default" value="1" {{ old('is_default', $contact->is_default) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_default">Contatto predefinito</label>
        </div>

        <div class="mb-3">
            <label for="notes">Note</label>
            <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes', $contact->notes) }}</textarea>
        </div>

        <button type="submit" class="btn btn-primary">Aggiorna</button>
        <a href="{{ $contact->subject ? route('subjects.show', $contact->subject) : route('subjects.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection
