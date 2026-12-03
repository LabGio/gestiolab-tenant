<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>WorkOrder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <style>
        :root {
            --wo-ink: #14213d;
            --wo-accent: #fca311;
            --wo-accent-soft: #ffe7b8;
            --wo-paper: #fffdf8;
            --wo-muted: #6c7a89;
            --wo-border: rgba(20, 33, 61, 0.08);
            --wo-success: #1f8a70;
            --wo-shadow: 0 18px 50px rgba(20, 33, 61, 0.10);
        }

        body.worker-portal-body {
            min-height: 100vh;
            color: var(--wo-ink);
            background:
                radial-gradient(circle at top left, rgba(252, 163, 17, 0.22), transparent 24%),
                radial-gradient(circle at top right, rgba(20, 33, 61, 0.14), transparent 18%),
                linear-gradient(180deg, #f7f3ea 0%, #eef3f8 45%, #f7fafc 100%);
        }

        .wo-topbar {
            background: rgba(20, 33, 61, 0.92);
            backdrop-filter: blur(12px);
            box-shadow: 0 14px 35px rgba(20, 33, 61, 0.18);
        }

        .wo-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            color: #fff;
            font-weight: 700;
            letter-spacing: 0.02em;
            text-decoration: none;
        }

        .wo-brand-mark {
            width: 2.25rem;
            height: 2.25rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 14px;
            background: linear-gradient(135deg, var(--wo-accent), #ffd27e);
            color: var(--wo-ink);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.35);
        }

        .wo-shell {
            max-width: 980px;
        }

        .wo-page-intro {
            position: relative;
            overflow: hidden;
            padding: 1.35rem 1.4rem;
            border: 1px solid rgba(255, 255, 255, 0.4);
            border-radius: 24px;
            background: linear-gradient(145deg, rgba(255, 253, 248, 0.94), rgba(255, 247, 229, 0.88));
            box-shadow: var(--wo-shadow);
        }

        .wo-page-intro::after {
            content: '';
            position: absolute;
            top: -28px;
            right: -22px;
            width: 120px;
            height: 120px;
            border-radius: 999px;
            background: radial-gradient(circle, rgba(252, 163, 17, 0.28) 0%, rgba(252, 163, 17, 0) 72%);
        }

        .wo-card {
            border: 1px solid var(--wo-border);
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.84);
            box-shadow: var(--wo-shadow);
        }

        .wo-card .card-body {
            padding: 1.2rem;
        }

        .wo-kicker {
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--wo-muted);
        }

        .wo-status-pill,
        .wo-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.45rem 0.7rem;
            border-radius: 999px;
            font-size: 0.84rem;
            font-weight: 600;
            line-height: 1;
        }

        .wo-chip {
            background: rgba(20, 33, 61, 0.06);
            color: var(--wo-ink);
        }

        .wo-stat {
            height: 100%;
            padding: 1rem;
            border-radius: 18px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.9), rgba(244, 246, 249, 0.92));
            border: 1px solid var(--wo-border);
        }

        .wo-stat-value {
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--wo-ink);
        }

        .wo-list-card {
            display: block;
            color: inherit;
            text-decoration: none;
            transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
        }

        .wo-list-card:hover,
        .wo-list-card:focus {
            transform: translateY(-2px);
            border-color: rgba(252, 163, 17, 0.38);
            box-shadow: 0 20px 45px rgba(20, 33, 61, 0.14);
        }

        .wo-muted {
            color: var(--wo-muted);
        }

        .wo-actions {
            display: grid;
            gap: 0.75rem;
        }

        .wo-form-label {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--wo-ink);
        }

        .wo-canvas-wrap {
            overflow: hidden;
            border: 1px solid rgba(20, 33, 61, 0.12);
            border-radius: 20px;
            background:
                linear-gradient(180deg, rgba(255,255,255,0.94), rgba(247,249,251,0.94)),
                repeating-linear-gradient(0deg, transparent, transparent 28px, rgba(20,33,61,0.04) 29px, transparent 30px);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.7);
        }

        .wo-table thead th {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--wo-muted);
            border-bottom-width: 1px;
        }

        .wo-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .wo-history-list {
            display: grid;
            gap: 0.9rem;
        }

        .wo-history-entry {
            padding: 1rem;
            border: 1px solid var(--wo-border);
            border-radius: 14px;
            background: rgba(247, 249, 251, 0.8);
        }

        .wo-history-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
            margin-top: 0.9rem;
        }

        .wo-history-meta span {
            display: block;
            margin-bottom: 0.15rem;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--wo-muted);
        }

        .wo-history-meta strong {
            display: block;
            overflow-wrap: anywhere;
            font-size: 0.9rem;
        }

        .wo-history-note {
            margin-top: 0.9rem;
            padding: 0.75rem;
            border-left: 3px solid var(--wo-accent);
            background: rgba(252, 163, 17, 0.08);
            overflow-wrap: anywhere;
            white-space: pre-line;
        }

        .wo-history-actions {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.5rem;
            margin-top: 0.9rem;
        }

        .wo-history-actions > *,
        .wo-history-actions .btn {
            width: 100%;
        }

        .wo-alert {
            border: 0;
            border-radius: 18px;
            box-shadow: 0 12px 28px rgba(20, 33, 61, 0.08);
        }

        @media (max-width: 575.98px) {
            .wo-card .card-body,
            .wo-page-intro {
                padding: 1rem;
            }

            .wo-stat-value {
                font-size: 1.2rem;
            }

            .wo-history-meta,
            .wo-history-actions {
                grid-template-columns: 1fr;
            }
        }
    </style>
    @stack('styles')
</head>
<body class="worker-portal-body">
    <nav class="navbar wo-topbar navbar-dark">
        <div class="container">
            <a class="wo-brand" href="{{ route('wo.work-orders.index') }}">
                <span class="wo-brand-mark">WO</span>
                <span>
                    <span class="d-block lh-1">WorkOrder</span>
                    <small class="d-block text-white-50 fw-normal">Portale operaio</small>
                </span>
            </a>
            @auth('worker')
                <div class="d-flex align-items-center gap-2">
                    @if(app(\App\Services\TenantFeatures::class)->enabled('agenda'))
                        <a href="{{ route('wo.agenda.index') }}" class="btn btn-outline-light btn-sm {{ request()->routeIs('wo.agenda.*') ? 'active' : '' }}">Agenda</a>
                    @endif
                    @if(app(\App\Services\TenantFeatures::class)->enabled('workorder'))
                        <a href="{{ route('wo.work-orders.index') }}" class="btn btn-outline-light btn-sm {{ request()->routeIs('wo.work-orders.*') ? 'active' : '' }}">WorkOrder</a>
                    @endif
                    <div class="text-end text-white-50 small d-none d-sm-block">
                        <div class="text-white fw-semibold">{{ auth('worker')->user()->name }}</div>
                        <div>Operaio attivo</div>
                    </div>
                    <form method="POST" action="{{ route('wo.logout') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-outline-light btn-sm">Logout</button>
                    </form>
                </div>
            @endauth
        </div>
    </nav>

    <main class="py-4 py-sm-5">
        <div class="container wo-shell">
            @if(session('success'))
                <div class="alert alert-success wo-alert">{{ session('success') }}</div>
            @endif
            @if(session('warning'))
                <div class="alert alert-warning wo-alert">{{ session('warning') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger wo-alert">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger wo-alert">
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/tom-select/dist/js/tom-select.complete.min.js"></script>
    @stack('scripts')
</body>
</html>
