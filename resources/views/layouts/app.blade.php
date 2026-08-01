<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Laravel') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

    @vite(['resources/css/app.css','resources/js/app.js'])
    <style>
        .navbar-logo {
            height: 3rem;
            width: auto;
            margin-right: 0.5rem;
            filter: drop-shadow(0 2px 6px rgba(0, 0, 0, 0.25));
        }

        /* Uniforma tutte le pagine index allo stile di subjects.index */
        .page-index .table-responsive {
            border: 1px solid var(--bs-border-color);
            border-radius: 0.5rem;
            background-color: var(--bs-body-bg);
            box-shadow: var(--bs-box-shadow-sm);
            overflow-x: auto;
            overflow-y: visible;
        }

        .page-index .table-responsive .dropdown,
        .page-index .table-responsive .dropup,
        .page-index .table-responsive .btn-group {
            position: static;
        }

        .page-index .table-responsive .action-menu {
            z-index: 1080;
        }

        .page-index .table-responsive > .table {
            margin-bottom: 0;
        }

        .page-index :not(.table-responsive) > table.table:not(.table-borderless) {
            border: 1px solid var(--bs-border-color);
            border-radius: 0.5rem;
            overflow: hidden;
            box-shadow: var(--bs-box-shadow-sm);
            margin-bottom: 0;
        }

        .page-index .table > thead > tr > th {
            background-color: var(--bs-tertiary-bg);
            border-bottom: 1px solid var(--bs-border-color);
            font-weight: 600;
        }

        .page-index .table > :not(caption) > * > * {
            padding: 0.625rem 0.75rem;
            border-color: var(--bs-border-color-translucent);
            vertical-align: middle;
        }

        .page-index .table-striped > tbody > tr:nth-of-type(odd) > * {
            --bs-table-accent-bg: rgba(var(--bs-secondary-rgb), 0.04);
        }
    </style>

</head>
<body class="{{ request()->routeIs('*.index') ? 'page-index' : '' }}">
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="{{ route('dashboard') }}">
                <img src="{{ asset('images/logosenzascritta.png') }}" alt="Logo {{ config('app.name', 'Laravel') }}" class="navbar-logo">
                {{ config('app.name', 'Laravel') }} {{ config('app.version', '1.0') }}
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNavbar">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item dropdown">
                        @php
                            $anagraficheActive = request()->routeIs('subjects.*')
                                || request()->routeIs('customers.*')
                                || request()->routeIs('suppliers.*')
                                || request()->routeIs('products.*');
                        @endphp
                        <a class="nav-link dropdown-toggle {{ $anagraficheActive ? 'active' : '' }}" href="#" id="anagraficheDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-card-list"></i> Anagrafiche
                        </a>
                        <ul class="dropdown-menu" aria-labelledby="anagraficheDropdown">
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('customers.*') || (request()->routeIs('subjects.*') && request('role') === 'customer') ? 'active' : '' }}" href="{{ route('subjects.index', ['role' => 'customer']) }}">
                                    <i class="bi bi-people me-2"></i> Clienti
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('suppliers.*') || (request()->routeIs('subjects.*') && request('role') === 'supplier') ? 'active' : '' }}" href="{{ route('subjects.index', ['role' => 'supplier']) }}">
                                    <i class="bi bi-truck me-2"></i> Fornitori
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('products.*') ? 'active' : '' }}" href="{{ route('products.index') }}">
                                    <i class="bi bi-box-seam me-2"></i> Prodotti
                                </a>
                            </li>
                           </ul>
                    </li>

                    @if(config('features.assistance') || config('features.workorder'))
                        <li class="nav-item dropdown">
                            @php
                                $supportActive = request()->routeIs('subscriptions.*')
                                    || request()->routeIs('customer-subscriptions.*')
                                    || request()->routeIs('tickets.*')
                                    || request()->routeIs('work-orders.*')
                                    || request()->routeIs('workers.*')
                                    || request()->routeIs('work-teams.*');
                            @endphp
                            <a class="nav-link dropdown-toggle {{ $supportActive ? 'active' : '' }}" href="#" id="supportDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-headset"></i> Assistenza
                            </a>
                            <ul class="dropdown-menu" aria-labelledby="supportDropdown">
                                @if(config('features.assistance'))
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('subscriptions.*') ? 'active' : '' }}" href="{{ route('subscriptions.index') }}">
                                            <i class="bi bi-clock-history me-2"></i> Abbonamenti
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('customer-subscriptions.*') ? 'active' : '' }}" href="{{ route('customer-subscriptions.index') }}">
                                            <i class="bi bi-people me-2"></i> Abbonamenti Clienti
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('tickets.*') ? 'active' : '' }}" href="{{ route('tickets.index') }}">
                                            <i class="bi bi-ticket-perforated me-2"></i> Ticket
                                        </a>
                                    </li>
                                @endif

                                @if(config('features.workorder'))
                                    @if(config('features.assistance'))
                                        <li><hr class="dropdown-divider"></li>
                                    @endif
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('work-orders.*') ? 'active' : '' }}" href="{{ route('work-orders.index') }}">
                                            <i class="bi bi-tools me-2"></i> WorkOrder
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('workers.*') ? 'active' : '' }}" href="{{ route('workers.index') }}">
                                            <i class="bi bi-person-badge me-2"></i> Operai
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('work-teams.*') ? 'active' : '' }}" href="{{ route('work-teams.index') }}">
                                            <i class="bi bi-diagram-3 me-2"></i> Team
                                        </a>
                                    </li>
                                @endif
                            </ul>
                        </li>
                    @endif

                    @if(config('features.sales_agents'))
                        <li class="nav-item dropdown">
                            @php
                                $salesActive = request()->routeIs('sales-cases.*') || request()->routeIs('agents.*');
                            @endphp
                            <a class="nav-link dropdown-toggle {{ $salesActive ? 'active' : '' }}" href="#" id="salesDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-briefcase"></i> Commerciale
                            </a>
                            <ul class="dropdown-menu" aria-labelledby="salesDropdown">
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('sales-cases.*') ? 'active' : '' }}" href="{{ route('sales-cases.index') }}">
                                        <i class="bi bi-kanban me-2"></i> Pratiche agenti
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('sales-cases.report') ? 'active' : '' }}" href="{{ route('sales-cases.report') }}">
                                        <i class="bi bi-bar-chart-line me-2"></i> Report esiti
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('agents.*') ? 'active' : '' }}" href="{{ route('agents.index') }}">
                                        <i class="bi bi-person-vcard me-2"></i> Agenti
                                    </a>
                                </li>
                            </ul>
                        </li>
                    @endif

                    @if(config('features.agenda'))
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('agenda-items.*') ? 'active' : '' }}" href="{{ route('agenda-items.index') }}">
                                <i class="bi bi-calendar-check"></i> Agenda
                            </a>
                        </li>
                    @endif

                    <li class="nav-item dropdown">
                        @php
                            $documentsActive = request()->routeIs('quotes.*')
                                || request()->routeIs('orders.*')
                                || request()->routeIs('ddts.*')
                                || request()->routeIs('invoices.*')
                                || request()->routeIs('credit-notes.*')
                                || request()->routeIs('passive-invoices.*')
                                || request()->routeIs('notifications.*')
                                || request()->routeIs('third-party-price-lists.*')
                                || request()->routeIs('inbound-ddts.*')
                                || request()->routeIs('third-party.*');
                        @endphp
                        <a class="nav-link dropdown-toggle {{ $documentsActive ? 'active' : '' }}" href="#" id="documentsDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-folder2-open"></i> Documenti
                        </a>
                        <ul class="dropdown-menu" aria-labelledby="documentsDropdown">
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('quotes.*') ? 'active' : '' }}" href="{{ route('quotes.index') }}">
                                    <i class="bi bi-file-earmark-text me-2"></i> Preventivi
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('orders.*') ? 'active' : '' }}" href="{{ route('orders.index') }}">
                                    <i class="bi bi-cart-check me-2"></i> Ordini
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('ddts.*') ? 'active' : '' }}" href="{{ route('ddts.index') }}">
                                    <i class="bi bi-truck me-2"></i> DDT
                                </a>
                            </li>
                            @if(config('features.third_party'))
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('inbound-ddts.*') ? 'active' : '' }}" href="{{ route('inbound-ddts.index') }}">
                                        <i class="bi bi-box-arrow-in-down me-2"></i> DDT Carico C/T
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('third-party-price-lists.*') ? 'active' : '' }}" href="{{ route('third-party-price-lists.index') }}">
                                        <i class="bi bi-tags me-2"></i> Listini C/T
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('processing-types.*') ? 'active' : '' }}" href="{{ route('processing-types.index') }}">
                                        <i class="bi bi-tools me-2"></i> Lavorazioni C/T
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('third-party.reports.availability') ? 'active' : '' }}" href="{{ route('third-party.reports.availability') }}">
                                        <i class="bi bi-clipboard-data me-2"></i> Verifica C/T
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('third-party.reports.movements') ? 'active' : '' }}" href="{{ route('third-party.reports.movements') }}">
                                        <i class="bi bi-bar-chart-line me-2"></i> Report C/T
                                    </a>
                                </li>
                            @endif
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('invoices.*') ? 'active' : '' }}" href="{{ route('invoices.index') }}">
                                    <i class="bi bi-receipt me-2"></i> Fatture
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('credit-notes.*') ? 'active' : '' }}" href="{{ route('credit-notes.index') }}">
                                    <i class="bi bi-receipt-cutoff me-2"></i> Note di Credito
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('passive-invoices.*') ? 'active' : '' }}" href="{{ route('passive-invoices.dashboard') }}">
                                    <i class="bi bi-box-arrow-in-down me-2"></i> Fatture Passive
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item {{ request()->routeIs('notifications.*') ? 'active' : '' }}" href="{{ route('notifications.index') }}">
                                    <i class="bi bi-bell me-2"></i> Notifiche
                                </a>
                            </li>
                        </ul>
                    </li>

                    @role('admin')
                        @if(config('features.accounting'))
                            <li class="nav-item dropdown">
                                @php
                                    $accountingActive = request()->routeIs('accounting.*');
                                @endphp
                                <a class="nav-link dropdown-toggle {{ $accountingActive ? 'active' : '' }}" href="#" id="accountingDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="bi bi-calculator"></i> Contabilità
                                </a>
                                <ul class="dropdown-menu" aria-labelledby="accountingDropdown">
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('accounting.dashboard') ? 'active' : '' }}" href="{{ route('accounting.dashboard') }}">
                                            <i class="bi bi-speedometer2 me-2"></i> Dashboard
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('accounting.prima-nota.*') ? 'active' : '' }}" href="{{ route('accounting.prima-nota.index') }}">
                                            <i class="bi bi-journal-text me-2"></i> Prima Nota
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('accounting.scadenze.*') ? 'active' : '' }}" href="{{ route('accounting.scadenze.index') }}">
                                            <i class="bi bi-calendar-check me-2"></i> Scadenze
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('accounting.pagamenti.*') ? 'active' : '' }}" href="{{ route('accounting.pagamenti.index') }}">
                                            <i class="bi bi-cash-coin me-2"></i> Pagamenti
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <a class="dropdown-item {{ request()->routeIs('accounting.piano-dei-conti.*') ? 'active' : '' }}" href="{{ route('accounting.piano-dei-conti.index') }}">
                                            <i class="bi bi-diagram-3 me-2"></i> Piano dei conti
                                        </a>
                                    </li>
                                </ul>
                            </li>
                        @endif
                        <li class="nav-item dropdown">
                            @php
                                $opzioniActive = request()->routeIs('company.*')
                                    || request()->routeIs('payment-methods.*')
                                    || request()->routeIs('ddt-options.*')
                                    || request()->routeIs('audit.*')
                                    || request()->routeIs('users.*')
                                    || request()->routeIs('statistics.*')
                                    || request()->routeIs('fatturapa.json-test');
                            @endphp
                            <a class="nav-link dropdown-toggle {{ $opzioniActive ? 'active' : '' }}" href="#" id="opzioniDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-gear"></i> Opzioni
                            </a>
                            <ul class="dropdown-menu" aria-labelledby="opzioniDropdown">
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('company.*') ? 'active' : '' }}" href="{{ route('company.index') }}">
                                        <i class="bi bi-building me-2"></i> Azienda
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('audit.*') ? 'active' : '' }}" href="{{ route('audit.index') }}">
                                        <i class="bi bi-journal-text me-2"></i> Audit
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('payment-methods.*') ? 'active' : '' }}" href="{{ route('payment-methods.index') }}">
                                        <i class="bi bi-cash-stack me-2"></i> Modalità pagamento
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('ddt-options.*') ? 'active' : '' }}" href="{{ route('ddt-options.index') }}">
                                        <i class="bi bi-list-check me-2"></i> Opzioni DDT
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('statistics.*') ? 'active' : '' }}" href="{{ route('statistics.index') }}">
                                        <i class="bi bi-bar-chart me-2"></i> Statistiche
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('fatturapa.json-test') ? 'active' : '' }}" href="{{ route('fatturapa.json-test', ['source' => 'pool']) }}" target="_blank" rel="noopener">
                                        <i class="bi bi-code-square me-2"></i> Test JSON
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}">
                                        <i class="bi bi-people me-2"></i> Utenti
                                    </a>
                                </li>
                            </ul>
                        </li>
                    @endrole
                </ul>
                <ul class="navbar-nav ms-auto mb-2 mb-lg-0 align-items-lg-center">
                    @guest
                        <li class="nav-item">
                            <a class="btn btn-outline-light me-2" href="{{ route('login') }}">Login</a>
                        </li>
                    @else
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle d-flex align-items-center text-white" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <div class="user-avatar bg-light text-primary rounded-circle me-2 d-flex align-items-center justify-content-center">
                                    {{ strtoupper(substr(auth()->user()->name,0,1)) }}
                                </div>
                                <span>{{ auth()->user()->name }}</span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                                <li><a class="dropdown-item" href="{{ route('profile') }}">Profilo</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form method="POST" action="{{ route('logout') }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="dropdown-item">Logout</button>
                                    </form>
                                </li>
                            </ul>
                        </li>
                    @endguest
                </ul>
            </div>
        </div>
    </nav>

    <main class="py-4">
        @if(session('success'))
            <div class="container mt-3">
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
        @endif

        @if(session('error_html'))
            <div class="container mt-3">
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {!! session('error_html') !!}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
        @elseif(session('error'))
            <div class="container mt-3">
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
        @endif

        @if(session('warning'))
            <div class="container mt-3">
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    {{ session('warning') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
        @endif

        @if($errors->any())
            <div class="container mt-3">
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        @yield('content')
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Tom Select (searchable selects) -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select/dist/js/tom-select.complete.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            try {
                document.querySelectorAll('select[name="customer_name"]').forEach(function(el) {
                    if (!el.classList.contains('ts-initialized')) {
                        new TomSelect(el, { create: false, allowEmptyOption: true, maxOptions: 1000 });
                        el.classList.add('ts-initialized');
                    }
                });
            } catch (e) {
                // ignore if TomSelect not available
            }
        });
    </script>
    @yield('scripts')
    @stack('scripts')
</body>
</html>
