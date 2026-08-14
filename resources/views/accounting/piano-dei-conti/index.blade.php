@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1><i class="bi bi-diagram-3 me-2"></i>Piano dei conti</h1>
            <div class="text-muted">{{ $piano->name ?? '—' }} @if($company)· Azienda: {{ $company->company_name }}@endif</div>
        </div>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('accounting.dashboard') }}" class="btn btn-outline-secondary">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
            <a href="{{ route('accounting.codici-iva.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-percent"></i> Codici IVA
            </a>
            <a href="{{ route('accounting.conti.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-lg"></i> Nuovo conto
            </a>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('accounting.piano-dei-conti.index') }}" class="d-flex align-items-center flex-wrap" style="gap: .75rem;">
                <div>
                    <label for="q" class="visually-hidden">Cerca per codice o nome</label>
                    <input
                        type="search"
                        class="form-control form-control-sm"
                        id="q"
                        name="q"
                        value="{{ $search }}"
                        placeholder="Cerca per codice o nome"
                    >
                </div>
                <div class="form-check mb-0">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        id="solo_attivi"
                        name="solo_attivi"
                        value="1"
                        {{ $showOnlyActive ? 'checked' : '' }}
                    >
                    <label class="form-check-label" for="solo_attivi">
                        Visualizza solo attivi
                    </label>
                </div>
                <button type="submit" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-funnel"></i> Applica
                </button>
                @if($showOnlyActive || $search !== '')
                    <a href="{{ route('accounting.piano-dei-conti.index') }}" class="btn btn-link btn-sm text-decoration-none">Azzera filtro</a>
                @endif
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            @php
                $visibleContoIds = $conti->pluck('id');
                $contiByParent = $conti->groupBy(fn ($conto) => $conto->parent_id ?? 0);
                $rootConti = $conti
                    ->filter(fn ($conto) => ! $conto->parent_id || ! $visibleContoIds->contains($conto->parent_id))
                    ->sortBy(fn ($conto) => sprintf('%d-%s', $matchingContoIds->contains($conto->id) ? 0 : 1, $conto->code))
                    ->values();
            @endphp
            <div class="table-responsive">
                <table class="table table-striped mb-0 align-middle">
                    <thead>
                        <tr>
                            <th style="width: 120px;">Codice</th>
                            <th>Nome</th>
                            <th style="width: 150px;">Tipo</th>
                            <th style="width: 150px;">Sistema</th>
                            <th style="width: 180px;">IVA default</th>
                            <th style="width: 130px;">Deducibilità</th>
                            <th style="width: 150px;">Movimentabile</th>
                            <th style="width: 120px;">Attivo</th>
                            <th style="width: 140px;" class="text-end">Azioni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if($conti->isNotEmpty())
                            <tr class="table-light">
                                <td colspan="9">
                                    <div class="d-flex justify-content-end" style="gap: .5rem;">
                                        <button type="button" class="btn btn-sm btn-outline-secondary js-expand-all">Espandi tutti</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary js-collapse-all">Collassa tutti</button>
                                    </div>
                                </td>
                            </tr>
                            @include('accounting.piano-dei-conti._conto_rows', [
                                'contiByParent' => $contiByParent,
                                'parentId' => 0,
                                'depth' => 0,
                                'ancestorIds' => [],
                                'showOnlyActive' => $showOnlyActive,
                                'contiAtLevel' => $rootConti,
                            ])
                        @else
                            <tr><td colspan="9" class="text-center text-muted py-4">Nessun conto</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const collapsedIds = new Set();
    const storageKey = 'accounting.piano-dei-conti.collapsed.{{ $piano->id }}';

    function getVisibleToggleIds() {
        return Array.from(document.querySelectorAll('.js-tree-toggle')).map(function (button) {
            return button.dataset.contoId;
        });
    }

    function persistCollapsedIds() {
        try {
            const visibleToggleIds = new Set(getVisibleToggleIds());
            const persistedIds = Array.from(collapsedIds).filter(function (contoId) {
                return visibleToggleIds.has(contoId);
            });

            window.localStorage.setItem(storageKey, JSON.stringify(persistedIds));
        } catch (error) {
            // Ignore storage failures and keep the tree functional.
        }
    }

    function hydrateCollapsedIds() {
        try {
            const storedValue = window.localStorage.getItem(storageKey);
            if (!storedValue) {
                return;
            }

            const visibleToggleIds = new Set(getVisibleToggleIds());

            JSON.parse(storedValue).forEach(function (contoId) {
                const normalizedId = String(contoId);

                if (visibleToggleIds.has(normalizedId)) {
                    collapsedIds.add(normalizedId);
                }
            });
        } catch (error) {
            // Ignore invalid persisted state and keep the tree functional.
        }
    }

    function updateTreeVisibility() {
        document.querySelectorAll('tr[data-conto-id]').forEach(function (row) {
            const ancestors = (row.dataset.ancestorIds || '')
                .split(',')
                .filter(Boolean);

            const isHidden = ancestors.some(function (ancestorId) {
                return collapsedIds.has(ancestorId);
            });

            row.classList.toggle('d-none', isHidden);
        });

        document.querySelectorAll('.js-tree-toggle').forEach(function (button) {
            const contoId = button.dataset.contoId;
            const expanded = !collapsedIds.has(contoId);
            const icon = button.querySelector('.js-tree-toggle-icon');

            button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            if (icon) {
                icon.classList.toggle('bi-chevron-down', expanded);
                icon.classList.toggle('bi-chevron-right', !expanded);
            }
        });

        persistCollapsedIds();
    }

    document.querySelectorAll('.js-tree-toggle').forEach(function (button) {
        button.addEventListener('click', function () {
            const contoId = button.dataset.contoId;

            if (collapsedIds.has(contoId)) {
                collapsedIds.delete(contoId);
            } else {
                collapsedIds.add(contoId);
            }

            updateTreeVisibility();
        });
    });

    document.querySelector('.js-expand-all')?.addEventListener('click', function () {
        collapsedIds.clear();
        updateTreeVisibility();
    });

    document.querySelector('.js-collapse-all')?.addEventListener('click', function () {
        document.querySelectorAll('.js-tree-toggle').forEach(function (button) {
            collapsedIds.add(button.dataset.contoId);
        });
        updateTreeVisibility();
    });

    if (@json($search === '')) {
        hydrateCollapsedIds();
    } else {
        document.querySelectorAll('tr[data-search-match="true"] .js-tree-toggle').forEach(function (button) {
            collapsedIds.add(button.dataset.contoId);
        });
    }
    updateTreeVisibility();

    document.querySelectorAll('.js-active-toggle-form').forEach(function (form) {
        form.addEventListener('submit', async function (event) {
            event.preventDefault();

            const button = form.querySelector('.js-active-toggle-button');

            if (!button || button.disabled) {
                return;
            }

            const originalText = button.textContent;
            button.disabled = true;
            button.textContent = '...';

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new URLSearchParams(new FormData(form)),
                });

                if (!response.ok) {
                    throw new Error('Errore durante l\'aggiornamento dello stato.');
                }

                const data = await response.json();

                button.textContent = data.label;
                button.classList.remove(button.dataset.activeClass, button.dataset.inactiveClass);
                button.classList.add(data.is_active ? button.dataset.activeClass : button.dataset.inactiveClass);

                const onlyActiveFilter = form.querySelector('input[name="solo_attivi"]');
                if (onlyActiveFilter && !data.is_active) {
                    const row = form.closest('tr');
                    const contoId = row?.dataset.contoId;

                    if (row) {
                        row.remove();
                    }

                    if (contoId) {
                        document.querySelectorAll('tr[data-ancestor-ids]').forEach(function (candidateRow) {
                            const ancestors = (candidateRow.dataset.ancestorIds || '').split(',').filter(Boolean);

                            if (ancestors.includes(contoId)) {
                                candidateRow.remove();
                            }
                        });
                    }
                }
            } catch (error) {
                button.textContent = originalText;
                window.alert(error.message || 'Errore durante l\'aggiornamento dello stato.');
            } finally {
                button.disabled = false;
            }
        });
    });
});
</script>
@endpush
