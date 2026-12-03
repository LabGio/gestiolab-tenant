@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-cart-check me-2"></i>Ordini</h1>
        <a href="{{ route('orders.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Nuovo Ordine
        </a>
    </div>
    @php
        $status_it = [
            'draft' => 'Bozza',
            'pending' => 'In attesa',
            'processing' => 'In lavorazione',
            'shipped' => 'Spedito',
            'delivered' => 'Consegnato',
            'new' => 'Nuovo',
            'confirmed' => 'Confermato',
        ];

        $status_color = [
            'draft' => 'text-warning',
            'pending' => 'text-warning',
            'processing' => 'text-primary',
            'shipped' => 'text-info',
            'delivered' => 'text-success',
            'new' => 'text-secondary',
            'confirmed' => 'text-primary',
        ];
    @endphp
    <div class="d-flex align-items-center flex-nowrap mb-3" style="gap: .5rem;">
        <form method="GET" action="{{ route('orders.index') }}" class="d-flex align-items-center flex-nowrap flex-grow-1" style="gap: .5rem;">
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
            <a href="{{ route('orders.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-x-circle"></i> Reset
            </a>
        </form>
        <form method="POST" action="{{ route('ddts.from_orders') }}" id="ddtFromOrdersForm" class="d-flex align-items-center ms-auto">
            @csrf
            <div id="selectedOrderIds"></div>
            <button type="button" class="btn btn-success" id="createDdtBtn" onclick="submitSelectedOrders()" disabled>
                <i class="bi bi-truck"></i> Nuovo DDT dagli ordini selezionati
            </button>
        </form>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="table-responsive">
    <table class="table table-striped mb-0" style="table-layout: fixed;">
        <thead>
            <tr>
                <th style="width: 44px;">
                    <input class="form-check-input" type="checkbox" onclick="toggleSelectAllOrders(this)" aria-label="Seleziona tutti">
                </th>
                <th style="width: 50px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'id','direction' => (request('sort')=='id' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">ID</a>
                    @if(request('sort') == 'id')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 140px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'order_number','direction' => (request('sort')=='order_number' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Numero</a>
                    @if(request('sort') == 'order_number')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 150px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'customer','direction' => (request('sort')=='customer' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Cliente</a>
                    @if(request('sort') == 'customer')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 120px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'order_date','direction' => (request('sort')=='order_date' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Data</a>
                    @if(request('sort') == 'order_date')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 100px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'total','direction' => (request('sort')=='total' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Totale</a>
                    @if(request('sort') == 'total')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 100px;">
                    <a href="{{ route('orders.index', array_merge(request()->query(), ['sort' => 'status','direction' => (request('sort')=='status' && request('direction')=='asc') ? 'desc' : 'asc'])) }}">Stato</a>
                    @if(request('sort') == 'status')
                        @if(request('direction') == 'asc') <span class="sort-arrow">&#9650;</span> @else <span class="sort-arrow">&#9660;</span> @endif
                    @endif
                </th>
                <th style="width: 250px;text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($orders as $order)
            <tr id="order_row_{{ $order->id }}">
                <td>
                    <input class="form-check-input order-select" type="checkbox" data-order-id="{{ $order->id }}" data-customer-id="{{ $order->customer_id }}" aria-label="Seleziona ordine">
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $order->id }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $order->order_number }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ optional($order->customer)->company_name }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $order->order_date ? $order->order_date->format('d/m/Y') : '' }}</td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <span class="order-total" style="font-size:1.15rem; font-weight:700; color:#000;">€ {{ number_format($order->total, 2, ',', '.') }}</span>
                </td>
                <td style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                    <i class="bi bi-circle-fill me-1 {{ $status_color[$order->status] ?? 'text-secondary' }}" style="font-size: .55rem; vertical-align: middle;"></i>
                    {{ $status_it[$order->status] ?? $order->status }}
                </td>
                <td style="text-align: right;">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-three-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end action-menu">
                            <li>
                                <a class="dropdown-item action-item action-view" href="{{ route('orders.show', $order) }}">
                                    <i class="bi bi-eye"></i> Visualizza
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item action-item action-edit" href="{{ route('orders.edit', $order) }}">
                                    <i class="bi bi-pencil"></i> Modifica
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item action-item action-pdf" href="{{ route('orders.pdf', $order) }}" target="_blank" rel="noopener">
                                    <i class="bi bi-file-pdf"></i> Scarica PDF
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('orders.destroy', $order) }}" method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questo ordine?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="dropdown-item action-item action-delete">
                                        <i class="bi bi-trash"></i> Elimina
                                    </button>
                                </form>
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
    <div class="d-flex justify-content-center mt-3">{{ $orders->appends(request()->query())->links('pagination::bootstrap-5') }}</div>

    <script>
        function updateCreateDdtButtonState() {
            var btn = document.getElementById('createDdtBtn');
            if (!btn) return;
            var checkedCount = document.querySelectorAll('.order-select:checked').length;
            btn.disabled = checkedCount === 0;
        }

        function getSelectedCustomerId() {
            var first = document.querySelector('.order-select:checked');
            return first ? first.getAttribute('data-customer-id') : null;
        }

        function updateRowStyles() {
            document.querySelectorAll('.order-select').forEach(function (cb) {
                var id = cb.getAttribute('data-order-id');
                if (!id) return;
                var row = document.getElementById('order_row_' + id);
                if (!row) return;

                if (cb.disabled) {
                    row.classList.add('table-secondary');
                    row.classList.add('text-muted');
                } else {
                    row.classList.remove('table-secondary');
                    row.classList.remove('text-muted');
                }
            });
        }

        function applyCustomerSelectionConstraint() {
            var selectedCustomerId = getSelectedCustomerId();

            if (!selectedCustomerId) {
                document.querySelectorAll('.order-select').forEach(function (cb) {
                    cb.disabled = false;
                });
                updateCreateDdtButtonState();
                updateRowStyles();
                return;
            }

            document.querySelectorAll('.order-select').forEach(function (cb) {
                var cbCustomerId = cb.getAttribute('data-customer-id');
                if (cbCustomerId !== selectedCustomerId) {
                    cb.checked = false;
                    cb.disabled = true;
                } else {
                    cb.disabled = false;
                }
            });

            updateCreateDdtButtonState();
            updateRowStyles();
        }

        function toggleSelectAllOrders(master) {
            var selectedCustomerId = getSelectedCustomerId();

            document.querySelectorAll('.order-select').forEach(function (cb) {
                if (cb.disabled) {
                    return;
                }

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

        function submitSelectedOrders() {
            var container = document.getElementById('selectedOrderIds');
            container.innerHTML = '';

            var selected = [];
            document.querySelectorAll('.order-select:checked').forEach(function (cb) {
                var id = cb.getAttribute('data-order-id');
                if (id) selected.push(id);
            });

            if (selected.length === 0) {
                alert('Seleziona almeno un ordine.');
                return;
            }

            selected.forEach(function (id) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'order_ids[]';
                input.value = id;
                container.appendChild(input);
            });

            document.getElementById('ddtFromOrdersForm').submit();
        }

        document.addEventListener('change', function (e) {
            if (e && e.target && e.target.classList && e.target.classList.contains('order-select')) {
                applyCustomerSelectionConstraint();
            }
        });

        updateCreateDdtButtonState();
        updateRowStyles();
    </script>
</div>
@endsection
