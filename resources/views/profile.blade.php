@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1><i class="bi bi-person-circle me-2"></i>Profilo</h1>
        <button type="submit" form="profile-form" class="btn btn-primary">
            <i class="bi bi-check2"></i> Salva modifiche
        </button>
    </div>

    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="bi bi-person-lines-fill me-2"></i>Dati account</h5>
        </div>

        <div class="card-body">
            <form id="profile-form" method="POST" action="{{ route('profile.update') }}" class="row g-3">
                @csrf
                @method('PUT')

                        <div class="col-12 col-md-6">
                            <label for="name" class="form-label">Nome</label>
                            <input
                                type="text"
                                name="name"
                                id="name"
                                class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name', auth()->user()->name) }}"
                                required
                                autocomplete="name"
                            >
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" id="email" class="form-control" value="{{ auth()->user()->email }}" disabled>
                        </div>

                        <div class="col-12 mt-2">
                            <hr>
                            <h6 class="text-muted mb-3"><i class="bi bi-shield-lock me-2"></i>Cambia password (opzionale)</h6>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="current_password" class="form-label">Password attuale</label>
                            <input
                                type="password"
                                name="current_password"
                                id="current_password"
                                class="form-control @error('current_password') is-invalid @enderror"
                                autocomplete="current-password"
                            >
                            @error('current_password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text">Obbligatoria solo se inserisci una nuova password.</div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="password" class="form-label">Nuova password</label>
                            <input
                                type="password"
                                name="password"
                                id="password"
                                class="form-control @error('password') is-invalid @enderror"
                                autocomplete="new-password"
                            >
                            @error('password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="password_confirmation" class="form-label">Conferma nuova password</label>
                            <input
                                type="password"
                                name="password_confirmation"
                                id="password_confirmation"
                                class="form-control"
                                autocomplete="new-password"
                            >
                        </div>

            </form>
        </div>
    </div>
</div>
@endsection
