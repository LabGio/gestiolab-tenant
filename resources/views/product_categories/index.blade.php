@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Categorie Prodotti</h1>
    <a href="{{ route('product-categories.create') }}" class="btn btn-primary mb-3">Aggiungi Categoria</a>

    <table class="table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nome</th>
                <th>Descrizione</th>
                <th>Parent</th>
                <th>Azioni</th>
            </tr>
        </thead>
        <tbody>
            @foreach($categories as $category)
            <tr>
                <td>{{ $category->id }}</td>
                <td>{{ $category->name }}</td>
                <td>{{ $category->description }}</td>
                <td>{{ optional($category->parent)->name }}</td>
                <td>
                    <a href="{{ route('product-categories.edit', $category) }}" class="btn btn-sm btn-warning">Modifica</a>
                    <form action="{{ route('product-categories.destroy', $category) }}" method="POST" style="display:inline;">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Eliminare questa categoria?')">Elimina</button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="d-flex justify-content-center">{{ $categories->links() }}</div>
</div>
@endsection
