@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-tags me-2"></i>Categorie Prodotti</h1>
        <div class="d-flex" style="gap: .5rem;">
            <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-box-seam"></i> Prodotti
            </a>
            <a href="{{ route('product-categories.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Nuova Categoria
            </a>
        </div>
    </div>

    <div class="card shadow-sm mt-3">
        <div class="card-header bg-white d-flex justify-content-end" style="gap: .5rem;">
            <button type="button" class="btn btn-sm btn-outline-primary" id="expand-all-categories">
                <i class="bi bi-arrows-expand"></i> Espandi tutto
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="collapse-all-categories">
                <i class="bi bi-arrows-collapse"></i> Comprimi tutto
            </button>
        </div>
        <div class="table-responsive">
    <table class="table table-striped mb-0">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nome</th>
                <th>Descrizione</th>
                <th style="text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @php
                $childrenByParent = [];
                $hasChildren = [];

                foreach ($categories as $categoryItem) {
                    $parentKey = $categoryItem->parent_id ?? 0;
                    $childrenByParent[$parentKey][] = $categoryItem;

                    if (!is_null($categoryItem->parent_id)) {
                        $hasChildren[$categoryItem->parent_id] = true;
                    }
                }

                $treeRows = [];

                $appendRows = function ($parentId, $level) use (&$appendRows, &$treeRows, $childrenByParent) {
                    $children = $childrenByParent[$parentId] ?? [];
                    usort($children, function ($left, $right) {
                        return strcasecmp($left->name, $right->name);
                    });

                    foreach ($children as $childCategory) {
                        $treeRows[] = ['category' => $childCategory, 'level' => $level];
                        $appendRows($childCategory->id, $level + 1);
                    }
                };

                $appendRows(0, 0);
            @endphp

            @foreach($treeRows as $row)
            @php
                $category = $row['category'];
                $level = $row['level'];
                $isRoot = $level === 0;
                $canExpand = !empty($hasChildren[$category->id]);
                $treePrefix = $level > 0
                    ? str_repeat('│&nbsp;&nbsp;', max(0, $level - 1)) . '└&nbsp;'
                    : '';
            @endphp
            <tr
                data-category-id="{{ $category->id }}"
                data-parent-id="{{ $category->parent_id ?? '' }}"
                data-level="{{ $level }}"
                data-expanded="false"
                class="{{ $isRoot ? '' : 'd-none' }}"
            >
                <td>{{ $category->id }}</td>
                <td>
                    <div class="d-flex align-items-center" style="padding-left: {{ $level * 1.25 }}rem;">
                        @if($level > 0)
                            <span class="text-muted me-1" style="font-family: monospace; white-space: nowrap;">{!! $treePrefix !!}</span>
                        @endif
                        @if($canExpand)
                            <button
                                type="button"
                                class="btn btn-sm btn-link p-0 me-2 text-decoration-none tree-toggle"
                                data-target-id="{{ $category->id }}"
                                aria-label="Espandi o comprimi"
                            >
                                <i class="bi bi-caret-right-fill"></i>
                            </button>
                        @else
                            <span class="me-2" style="width: 1rem;"></span>
                        @endif
                        <div class="d-flex flex-column">
                            <span class="{{ $isRoot ? 'fw-semibold' : '' }}">{{ $category->name }}</span>
                            @if(!$isRoot)
                                <small class="text-muted">figlia di {{ optional($category->parent)->name }}</small>
                            @endif
                        </div>
                    </div>
                </td>
                <td>{{ $category->description }}</td>
                <td style="text-align: right; white-space: nowrap;">
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-three-dots-vertical"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end action-menu">
                            <li>
                                <a class="dropdown-item action-item action-edit" href="{{ route('product-categories.edit', $category) }}">
                                    <i class="bi bi-pencil"></i> Modifica
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('product-categories.destroy', $category) }}" method="POST" onsubmit="return confirm('Eliminare questa categoria?')">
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
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const rows = Array.from(document.querySelectorAll('tr[data-category-id]'));
    const toggles = Array.from(document.querySelectorAll('.tree-toggle'));
    const expandAllBtn = document.getElementById('expand-all-categories');
    const collapseAllBtn = document.getElementById('collapse-all-categories');

    const rowById = new Map(rows.map(function (row) {
        return [row.dataset.categoryId, row];
    }));

    function directChildrenOf(parentId) {
        return rows.filter(function (row) {
            return row.dataset.parentId === String(parentId);
        });
    }

    function setToggleIcon(categoryId, isExpanded) {
        const icon = document.querySelector('.tree-toggle[data-target-id="' + categoryId + '"] i');
        if (!icon) {
            return;
        }

        icon.classList.toggle('bi-caret-right-fill', !isExpanded);
        icon.classList.toggle('bi-caret-down-fill', isExpanded);
    }

    function collapseBranch(categoryId) {
        directChildrenOf(categoryId).forEach(function (childRow) {
            childRow.classList.add('d-none');
            childRow.dataset.expanded = 'false';
            setToggleIcon(childRow.dataset.categoryId, false);
            collapseBranch(childRow.dataset.categoryId);
        });
    }

    function expandNode(categoryId) {
        directChildrenOf(categoryId).forEach(function (childRow) {
            childRow.classList.remove('d-none');
        });
    }

    function toggleNode(categoryId) {
        const nodeRow = rowById.get(String(categoryId));
        if (!nodeRow) {
            return;
        }

        const isExpanded = nodeRow.dataset.expanded === 'true';

        if (isExpanded) {
            collapseBranch(categoryId);
            nodeRow.dataset.expanded = 'false';
            setToggleIcon(categoryId, false);
            return;
        }

        expandNode(categoryId);
        nodeRow.dataset.expanded = 'true';
        setToggleIcon(categoryId, true);
    }

    toggles.forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            toggleNode(toggle.dataset.targetId);
        });
    });

    if (expandAllBtn) {
        expandAllBtn.addEventListener('click', function () {
            rows.forEach(function (row) {
                row.classList.remove('d-none');

                if (document.querySelector('.tree-toggle[data-target-id="' + row.dataset.categoryId + '"]')) {
                    row.dataset.expanded = 'true';
                    setToggleIcon(row.dataset.categoryId, true);
                }
            });
        });
    }

    if (collapseAllBtn) {
        collapseAllBtn.addEventListener('click', function () {
            rows.forEach(function (row) {
                row.dataset.expanded = 'false';
                setToggleIcon(row.dataset.categoryId, false);

                if (row.dataset.level !== '0') {
                    row.classList.add('d-none');
                }
            });
        });
    }
});
</script>
@endsection
