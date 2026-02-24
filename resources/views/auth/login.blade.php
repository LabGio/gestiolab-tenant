<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Laravel') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    @vite(['resources/css/app.css','resources/js/app.js'])
    <style>
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #f8fafc 0%, #eef2ff 45%, #e0f2fe 100%);
        }

        .login-wrapper {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }

        .login-card {
            border: 0;
            border-radius: 1rem;
            overflow: hidden;
            box-shadow: 0 20px 45px rgba(15, 23, 42, 0.12);
        }

        .login-brand {
            background: linear-gradient(135deg, #ffffff 0%, #ffffff 100%);
            color: #000000;
            padding: 2rem;
        }

        .brand-header {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            margin-bottom: 0.5rem;
        }

        .brand-logo {
            display: block;
            height: 5rem;
            width: auto;
            filter: drop-shadow(0 4px 10px rgba(0, 0, 0, 0.18));
        }

        .brand-subtitle {
            opacity: 0.9;
            margin-bottom: 0;
        }

        .login-body {
            padding: 2rem;
            background-color: #fff;
        }

        .login-footer-note {
            color: #64748b;
            font-size: 0.875rem;
            margin-top: 1rem;
            text-align: center;
        }

        .login-actions {
            display: grid;
            grid-template-columns: 1fr auto 1fr;
            align-items: center;
            column-gap: 0.75rem;
            margin-bottom: 0.5rem;
        }

        .login-actions .form-check {
            justify-self: start;
        }

        .login-actions .btn-primary {
            justify-self: center;
            padding-left: 2rem;
            padding-right: 2rem;
            padding-top: 0.6rem;
            padding-bottom: 0.6rem;
            font-size: 1.05rem;
        }

        .login-actions .forgot-link {
            justify-self: end;
        }
    </style>

</head>
<body>

    @php
        $appName = config('app.name', 'Gestiolab');
    @endphp

    <div class="login-wrapper">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-12 col-md-8 col-lg-6 col-xl-5">
                    <div class="card login-card">
                        <div class="login-brand">
                            <div class="brand-header">
                                <img src="{{ asset('images/logosenzascritta.png') }}" alt="Logo {{ $appName }}" class="brand-logo">
                                <h1 class="h3 mb-0 fw-bold">{{ $appName }}</h1>
                            </div>
                            <p class="brand-subtitle">Benvenuto! Accedi per continuare a gestire la tua attività.</p>
                        </div>

                        <div class="login-body">
                            <h2 class="h5 mb-3">Accesso area riservata</h2>
                        {{-- Flash messages --}}
                        @if(session('warning'))
                            <div class="alert alert-warning">{{ session('warning') }}</div>
                        @endif
                        @if(session('error'))
                            <div class="alert alert-danger">{{ session('error') }}</div>
                        @endif
                        @if(session('success'))
                            <div class="alert alert-success">{{ session('success') }}</div>
                        @endif

                        {{-- Validation errors --}}
                        @if($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                            <form method="POST" action="{{ route('login') }}">
                            @csrf

                                <div class="mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input id="email" type="email" class="form-control" name="email" value="{{ old('email') }}" required autofocus>
                                </div>

                                <div class="mb-3">
                                    <label for="password" class="form-label">Password</label>
                                    <input id="password" type="password" class="form-control" name="password" required>
                                </div>

                                <div class="login-actions">
                                    <div class="form-check mb-0">
                                        <input type="hidden" name="remember" value="0">
                                        <input type="checkbox" class="form-check-input" id="remember" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                                        <label class="form-check-label" for="remember">Ricordami</label>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Accedi</button>
                                    <a class="btn btn-link p-0 forgot-link" href="{{ route('password.request') }}">Password dimenticata?</a>
                                </div>

                                <p class="login-footer-note">&copy; {{ now()->year }} {{ $appName }}. Tutti i diritti riservati.</p>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</body>
</html>
