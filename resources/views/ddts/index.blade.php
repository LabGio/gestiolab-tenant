@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-truck me-2"></i>DDT</h1>
        <a href="{{ route('ddts.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuovo DDT
        </a>
    </div>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'confirmed' => 'Confermato',
            'sent' => 'Inviato',
            'delivered' => 'Consegnato',
        ];

        $status_color = [
            'draft' => 'text-warning',
            'confirmed' => 'text-primary',
            'sent' => 'text-primary',
            'delivered' => 'text-success',
        ];
    @endphp

    <div class="d-flex align-items-center flex-nowrap mb-3" style="gap: .5rem;">
        <form method="GET" action="{{ route('ddts.index') }}" class="d-flex align-items-center flex-nowrap flex-grow-1" style="gap: .5rem;">
            <input type="search" name="search" placeholder="Cerca... (numero, cliente, stato)" value="{{ request('search') }}" class="form-control" style="max-width: 360px;">
            <label for="per_page" class="mb-0">Elementi per pagina:</label>
            <select name="per_page" onchange="this.form.submit()" class="form-select" style="width: auto;">
                <option value="5" {{ request('per_page') == 5 ? 'selected' : '' }}>5</option>
                <option value="10" {{ request('per_page') == 10 || !request('per_page') ? 'selected' : '' }}>10</option>
                <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25</option>
                <option value="50" {{ request('per_page') == 50 ? 'selected' : '' }}>50</option>
            </select>
            <button type="submit" class="btn btn-outline-primary">
                <i class="bi bi-search"></i> Cerca
            </button>
            <a href="{{ route('ddts.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-x-circle"></i> Reset
            </a>
        </form>
        <form method="POST" action="{{ route('invoices.from_ddts') }}" id="invoiceFromDdtsForm" class="d-flex align-items-center ms-auto">
            @csrf
            <div id="selectedDdtIds"></div>
            <button type="button" class="btn btn-success" id="createInvoiceBtn" onclick="submitSelectedDdts()" disabled>
                <i class="bi bi-receipt"></i> Crea Fattura dai DDT selezionati
            </button>
        </form>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
        <table class="table table-striped mb-0" style="table-layout: fixed;">
        <thead>
            <tr>
                <th style="width: 44px;">
                    <input class="form-check-input" type="checkbox" onclick="toggleSelectAllDdts(this)" aria-label="Seleziona tutti">
                </th>
                <th style="width: 50px;">
                    <a href="{{ route('ddts.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                    @if(request('sort') == 'id')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 140px;">
                    <a href="{{ route('ddts.index', array_merge(request()->query(), ['sort' => 'ddt_number','direction' => (request('sort')=='ddt_number' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Numero DDT</a>
                    @if(request('sort') == 'ddt_number')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 150px;">
                    <a href="{{ route('ddts.index', array_merge(request()->query(), ['sort' => 'customer','direction' => (request('sort')=='customer' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Cliente</a>
                    @if(request('sort') == 'customer')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 120px;">
                    <a href="{{ route('ddts.index', array_merge(request()->query(), ['sort' => 'ddt_date','direction' => (request('sort')=='ddt_date' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Data</a>
                    @if(request('sort') == 'ddt_date')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 100px;">Totale</th>
                <th style="width: 100px;">
                    <a href="{{ route('ddts.index', array_merge(request()->query(), ['sort' => 'status','direction' => (request('sort')=='status' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Stato</a>
                    @if(request('sort') == 'status')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 150px;">Tipo</th>
                <th style="width: 250px;text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ddts as $ddt)
            @php $invoiced = !empty($ddt->invoice_id); @endphp
            <tr id="ddt_row_{{ $ddt->id }}">
                <td>
                    <input class="form-check-input ddt-select" type="checkbox" data-ddt-id="{{ $ddt->id }}" data-customer-id="{{ $ddt->customer_id }}" {{ $invoiced ? 'disabled' : '' }} aria-label="Seleziona DDT">
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $ddt->id }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $ddt->ddt_number }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($ddt->customer)->company_name }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $ddt->ddt_date ? $ddt->ddt_date->format('d/m/Y') : '' }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <span class="order-total" style="font-size:1.15rem; font-weight:700; color:#000;">€ {{ number_format($ddt->total, 2, ',', '.') }}</span>
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <i class="bi bi-circle-fill me-1 {{ $status_color[$ddt->status] ?? 'text-secondary' }}" style="font-size: .55rem; vertical-align: middle;"></i>
                    {{ $status_it[$ddt->status] ?? $ddt->status }}
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    @if(($ddt->ddt_type ?? 'normal') === 'third_party_outbound')
                        Scarico C/T @if($ddt->principalCustomer) · {{ $ddt->principalCustomer->company_name }} @endif
                    @else
                        Normale
                    @endif
                </td>
                <td style="text-align: right;">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-three-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end action-menu">
                            <li>
                                <a class="dropdown-item action-item action-view" href="{{ route('ddts.show', $ddt) }}">
                                    <i class="bi bi-eye"></i> Visualizza
                                </a>
                            </li>
                            <li>
                                @if(!$invoiced && !$ddt->isReadOnly())
                                    <a class="dropdown-item action-item action-edit" href="{{ route('ddts.edit', $ddt) }}">
                                        <i class="bi bi-pencil"></i> Modifica
                                    </a>
                                @else
                                    <span class="dropdown-item text-muted">
                                        <i class="bi bi-lock"></i> Modifica bloccata
                                    </span>
                                @endif
                            </li>
                            <li>
                                <a class="dropdown-item action-item action-pdf" href="{{ route('ddts.pdf', $ddt) }}" target="_blank" rel="noopener">
                                    <i class="bi bi-file-pdf"></i> Scarica PDF
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                @if(!$invoiced && !$ddt->isReadOnly())
                                    <form action="{{ route('ddts.destroy', $ddt) }}" method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questo DDT?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="dropdown-item action-item action-delete">
                                            <i class="bi bi-trash"></i> Elimina
                                        </button>
                                    </form>
                                @else
                                    <span class="dropdown-item text-muted">
                                        <i class="bi bi-lock"></i> Eliminazione bloccata
                                    </span>
                                @endif
                            </li>
                        </ul>
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
        </div>
    </div>

    <script>
        function updateRowStyles() {
            // No-op: we keep table styling uniform like Orders index.
        }

        function updateInvoiceButtonState() {
            var btn = document.getElementById('createInvoiceBtn');
            if (!btn) return;
            var checkedCount = document.querySelectorAll('.ddt-select:checked').length;
            btn.disabled = checkedCount === 0;
        }

        function getSelectedCustomerId() {
            var first = document.querySelector('.ddt-select:checked');
            return first ? first.getAttribute('data-customer-id') : null;
        }

        function applyCustomerSelectionConstraint() {
            var selectedCustomerId = getSelectedCustomerId();

            // If none selected: enable all non-invoiced checkboxes
            if (!selectedCustomerId) {
                document.querySelectorAll('.ddt-select').forEach(function (cb) {
                    // Keep invoiced ones disabled
                    if (!cb.hasAttribute('disabled')) {
                        cb.disabled = false;
                    }
                });

                updateInvoiceButtonState();
                updateRowStyles();
                return;
            }

            // If one or more selected: disable checkboxes for other customers
            document.querySelectorAll('.ddt-select').forEach(function (cb) {
                // Skip invoiced ones (already disabled)
                if (cb.getAttribute('disabled') !== null) {
                    return;
                }

                var cbCustomerId = cb.getAttribute('data-customer-id');
                if (cbCustomerId !== selectedCustomerId) {
                    cb.checked = false;
                    cb.disabled = true;
                } else {
                    cb.disabled = false;
                }
            });

            updateInvoiceButtonState();
            updateRowStyles();
        }

        function toggleSelectAllDdts(master) {
            var selectedCustomerId = getSelectedCustomerId();
            document.querySelectorAll('.ddt-select').forEach(function (cb) {
                if (cb.getAttribute('disabled') !== null) {
                    return;
                }

                // If a customer is already selected, only toggle those checkboxes
                if (selectedCustomerId) {
                    var cbCustomerId = cb.getAttribute('data-customer-id');
                    if (cbCustomerId !== selectedCustomerId) {
                        return;
                    }
                }

                cb.checked = master.checked;
            });

            applyCustomerSelectionConstraint();
        }

        function submitSelectedDdts() {
            var container = document.getElementById('selectedDdtIds');
            container.innerHTML = '';

            var selected = [];
            document.querySelectorAll('.ddt-select:checked').forEach(function (cb) {
                var id = cb.getAttribute('data-ddt-id');
                if (id) selected.push(id);
            });

            if (selected.length === 0) {
                alert('Seleziona almeno un DDT non fatturato.');
                return;
            }

            selected.forEach(function (id) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ddt_ids[]';
                input.value = id;
                container.appendChild(input);
            });

            document.getElementById('invoiceFromDdtsForm').submit();
        }

        // Keep selection constrained to same customer
        document.addEventListener('change', function (e) {
            if (e && e.target && e.target.classList && e.target.classList.contains('ddt-select')) {
                applyCustomerSelectionConstraint();
            }
        });

        // Initial state
        updateInvoiceButtonState();
        updateRowStyles();
    </script>

    <div class="d-flex justify-content-center mt-3">{{ $ddts->appends(request()->query())->links('pagination::bootstrap-5') }}</div>
</div>

@endsection
