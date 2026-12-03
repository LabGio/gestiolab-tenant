@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h3 class="mb-0">Nuovo account</h3>
        <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('users.store') }}" class="row g-3">
                @csrf

                <div class="col-12">
                    <label for="name" class="form-label">Nome</label>
                    <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" required>
                    @error('name')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email') }}" required>
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12">
                    <div class="alert alert-info mb-0">
                        La password non viene impostata manualmente: dopo la creazione verrà inviata un'email di reset all'utente.
                    </div>
                </div>

                <div class="col-12">
                    <label for="role" class="form-label">Ruolo</label>
                    <select name="role" id="role" class="form-select @error('role') is-invalid @enderror" required>
                        <option value="">Seleziona un ruolo</option>
                        @foreach($roles as $role)
                            <option value="web:{{ $role->name }}" @selected(old('role', request('role')) === 'web:'.$role->name)>{{ $role->name }} (gestionale)</option>
                        @endforeach
                        @if(app(\App\Services\TenantFeatures::class)->enabled('workorder'))
                            <option value="worker" @selected(old('role', request('role')) === 'worker')>Operaio</option>
                        @endif
                        @if(app(\App\Services\TenantFeatures::class)->enabled('sales_agents'))
                            <option value="agent" @selected(old('role', request('role')) === 'agent')>Agente</option>
                        @endif
                    </select>
                    @error('role')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 form-check ms-2">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="is_active" value="1" class="form-check-input" @checked(old('is_active', true))>
                    <label for="is_active" class="form-check-label">Account attivo</label>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Crea</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
