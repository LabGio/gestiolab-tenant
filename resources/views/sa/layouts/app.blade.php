<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sales Agent Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <style>
        :root {
            --sa-ink: #213547;
            --sa-accent: #d97706;
            --sa-paper: #fffaf2;
            --sa-soft: #f6efe2;
            --sa-border: rgba(33, 53, 71, 0.12);
            --sa-shadow: 0 18px 40px rgba(33, 53, 71, 0.10);
        }

        body.agent-portal-body {
            min-height: 100vh;
            color: var(--sa-ink);
            background:
                radial-gradient(circle at top right, rgba(217, 119, 6, 0.20), transparent 20%),
                linear-gradient(180deg, #fcfbf7 0%, #f4ede2 48%, #f6f8fb 100%);
        }

        .sa-topbar {
            background: rgba(33, 53, 71, 0.94);
            box-shadow: 0 14px 36px rgba(33, 53, 71, 0.18);
        }

        .sa-card {
            border: 1px solid var(--sa-border);
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.88);
            box-shadow: var(--sa-shadow);
        }

        .sa-hero {
            padding: 1.25rem 1.4rem;
            border-radius: 24px;
            background: linear-gradient(135deg, rgba(255,255,255,0.92), rgba(255,244,226,0.92));
            border: 1px solid rgba(255,255,255,0.55);
            box-shadow: var(--sa-shadow);
        }

        .sa-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
        }

        .sa-brand-mark {
            width: 2.25rem;
            height: 2.25rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 14px;
            background: linear-gradient(135deg, #f59e0b, #fed7aa);
            color: var(--sa-ink);
        }
    </style>
    @stack('styles')
</head>
<body class="agent-portal-body">
    <nav class="navbar sa-topbar navbar-dark">
        <div class="container">
            <a class="sa-brand" href="{{ route('sa.sales-cases.index') }}">
                <span class="sa-brand-mark">SA</span>
                <span>
                    <span class="d-block lh-1">Sales Portal</span>
                    <small class="d-block text-white-50 fw-normal">Portale agente</small>
                </span>
            </a>
            @auth('agent')
                <div class="d-flex align-items-center gap-2">
                    @if(app(\App\Services\TenantFeatures::class)->enabled('agenda'))
                        <a href="{{ route('sa.agenda.index') }}" class="btn btn-outline-light btn-sm {{ request()->routeIs('sa.agenda.*') ? 'active' : '' }}">Agenda</a>
                    @endif
                    @if(app(\App\Services\TenantFeatures::class)->enabled('sales_agents'))
                        <a href="{{ route('sa.sales-cases.index') }}" class="btn btn-outline-light btn-sm {{ request()->routeIs('sa.sales-cases.*') ? 'active' : '' }}">Pratiche</a>
                    @endif
                    <div class="text-end text-white-50 small d-none d-sm-block">
                        <div class="text-white fw-semibold">{{ auth('agent')->user()->name }}</div>
                        <div>Agente attivo</div>
                    </div>
                    <form method="POST" action="{{ route('sa.logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-light btn-sm">Logout</button>
                    </form>
                </div>
            @endauth
        </div>
    </nav>

    <main class="py-4 py-sm-5">
        <div class="container" style="max-width: 980px;">
            @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
            @if(session('warning'))<div class="alert alert-warning">{{ session('warning') }}</div>@endif
            @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            @if($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/tom-select/dist/js/tom-select.complete.min.js"></script>
    @stack('scripts')
</body>
</html>
