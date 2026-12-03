@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h3 class="mb-0">Modifica utente</h3>
        <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">Indietro</a>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="{{ route('users.update', $user) }}" class="row g-3">
                @csrf
                @method('PUT')

                <div class="col-12">
                    <label for="name" class="form-label">Nome</label>
                    <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $user->name) }}" required>
                    @error('name')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" name="email" id="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email) }}" required>
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="password" class="form-label">Nuova password (opzionale)</label>
                    <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror">
                    @error('password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Minimo 10 caratteri, almeno 1 maiuscolo, 1 numero e 1 simbolo.</div>
                </div>

                <div class="col-12 col-md-6">
                    <label for="password_confirmation" class="form-label">Conferma nuova password</label>
                    <input type="password" name="password_confirmation" id="password_confirmation" class="form-control">
                </div>

                <div class="col-12">
                    <label for="role" class="form-label">Ruolo</label>
                    @php $currentRole = $user->roles->pluck('name')->first(); @endphp
                    <select name="role" id="role" class="form-select @error('role') is-invalid @enderror" required>
                        <option value="">Seleziona un ruolo</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->name }}" @selected(old('role', $currentRole) === $role->name)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                    @error('role')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 form-check ms-2">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="is_active" value="1" class="form-check-input" @checked(old('is_active', $user->is_active))>
                    <label for="is_active" class="form-check-label">Account attivo</label>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Salva</button>
                </div>
            </form>

            <hr class="my-4">

            <form method="POST" action="{{ route('users.send_password_reset', $user) }}" onsubmit="return confirm('Inviare una mail di reset password a questo utente?')">
                @csrf
                <button type="submit" class="btn btn-outline-primary">Invia reset password</button>
            </form>
        </div>
    </div>
</div>
@endsection
