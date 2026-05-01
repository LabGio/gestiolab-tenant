@extends('sa.layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-4">
        <div class="card sa-card shadow-sm">
            <div class="card-body">
                <h1 class="h4 mb-3">Login agente</h1>

                <form method="POST" action="{{ route('sa.login.submit') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="{{ old('email') }}" required autofocus>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="remember" value="1" id="remember_agent">
                        <label class="form-check-label" for="remember_agent">Ricordami</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Accedi</button>
                </form>
            </div>
        </div>
        <div class="text-muted mt-3 small">
            Questo portale e dedicato agli agenti per accettare e aggiornare le pratiche commerciali assegnate.
        </div>
    </div>
</div>
@endsection
