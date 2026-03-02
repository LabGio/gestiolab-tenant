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
        <div class="table-responsive">
    <table class="table table-striped mb-0">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nome</th>
                <th>Descrizione</th>
                <th>Parent</th>
                <th style="text-align: right;">Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($categories as $category)
            <tr>
                <td>{{ $category->id }}</td>
                <td>{{ $category->name }}</td>
                <td>{{ $category->description }}</td>
                <td>{{ optional($category->parent)->name }}</td>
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

    <div class="d-flex justify-content-center mt-3">{{ $categories->links('pagination::bootstrap-5') }}</div>
</div>
@endsection
