@foreach(($contiAtLevel ?? $contiByParent->get($parentId, collect())) as $c)
    @php
        $children = $contiByParent->get($c->id, collect());
        $hasChildren = $children->isNotEmpty();
        $ancestorPath = implode(',', $ancestorIds);
        $indent = $depth * 1.25;
    @endphp
    <tr
        data-conto-id="{{ $c->id }}"
        data-ancestor-ids="{{ $ancestorPath }}"
        data-search-match="{{ $matchingContoIds->contains($c->id) ? 'true' : 'false' }}"
    >
        <td class="fw-semibold">{{ $c->formatted_code }}</td>
        <td>
            <div class="d-flex align-items-start" style="gap: .5rem; padding-left: {{ $indent }}rem;">
                @if($hasChildren)
                    <button
                        type="button"
                        class="btn btn-sm btn-link text-decoration-none p-0 js-tree-toggle"
                        data-conto-id="{{ $c->id }}"
                        aria-expanded="true"
                        aria-label="Espandi o collassa {{ $c->name }}"
                    >
                        <i class="bi bi-chevron-down js-tree-toggle-icon"></i>
                    </button>
                @else
                    <span style="width: 1rem; display: inline-block;"></span>
                @endif
                <div>
                    <div class="fw-semibold">{{ $c->name }}</div>
                    @if($c->description && $c->description !== $c->name)
                        <div class="text-muted small">{{ $c->description }}</div>
                    @endif
                    @if($c->parent)
                        <div class="text-muted small">Parent: {{ $c->parent->formatted_code }} - {{ $c->parent->name }}</div>
                    @endif
                </div>
            </div>
        </td>
        <td><span class="badge bg-light text-dark text-capitalize">{{ $c->type }}</span></td>
        <td>
            @if($c->system_key)
                <span class="badge bg-info text-dark">{{ $c->system_key }}</span>
            @else
                <span class="text-muted">—</span>
            @endif
        </td>
        <td>
            @if($c->defaultCodiceIva)
                <div class="fw-semibold">{{ $c->defaultCodiceIva->code }}</div>
                <div class="text-muted small">{{ $c->defaultCodiceIva->description }}</div>
            @else
                <span class="text-muted">—</span>
            @endif
        </td>
        <td>
            <span class="badge bg-light text-dark">{{ number_format((float) ($c->deducibilita_percentuale ?? 0), 2, ',', '.') }}%</span>
        </td>
        <td>
            <span class="badge {{ $c->is_postable ? 'bg-success' : 'bg-secondary' }}">
                {{ $c->is_postable ? 'SI' : 'NO' }}
            </span>
        </td>
        <td>
            <form method="POST" action="{{ route('accounting.conti.toggle-active', $c) }}" class="js-active-toggle-form">
                @csrf
                @method('PATCH')
                @if($showOnlyActive)
                    <input type="hidden" name="solo_attivi" value="1">
                @endif
                <button
                    type="submit"
                    class="btn btn-sm {{ $c->is_active ? 'btn-success' : 'btn-outline-secondary' }} js-active-toggle-button"
                    data-active-class="btn-success"
                    data-inactive-class="btn-outline-secondary"
                >
                    {{ $c->is_active ? 'SI' : 'NO' }}
                </button>
            </form>
        </td>
        <td class="text-end">
            @if($c->is_postable && (int) $c->level >= 3)
                <a href="{{ route('accounting.conti.edit', $c) }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-pencil"></i> Modifica
                </a>
            @else
                <span class="text-muted small">Nodo struttura</span>
            @endif
        </td>
    </tr>

    @include('accounting.piano-dei-conti._conto_rows', [
        'contiByParent' => $contiByParent,
        'parentId' => $c->id,
        'depth' => $depth + 1,
        'ancestorIds' => [...$ancestorIds, $c->id],
        'showOnlyActive' => $showOnlyActive,
        'matchingContoIds' => $matchingContoIds,
        'contiAtLevel' => null,
    ])
@endforeach
