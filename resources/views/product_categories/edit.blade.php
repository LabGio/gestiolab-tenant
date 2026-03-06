@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Modifica Categoria</h1>
        <a href="{{ route('product-categories.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Torna alle Categorie
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('product-categories.update', $category) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="mb-3">
            <label for="name">Nome</label>
            <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $category->name) }}" required>
        </div>
        <div class="mb-3">
            <label for="description">Descrizione</label>
            <textarea class="form-control" id="description" name="description">{{ old('description', $category->description) }}</textarea>
        </div>
        <div class="mb-3">
            <label for="parent_id">Categoria padre</label>
            <select name="parent_id" id="parent_id" class="form-select">
                <option value="">-- Nessuna categoria padre --</option>
                @foreach($parents as $id => $pname)
                    <option value="{{ $id }}" {{ old('parent_id', $category->parent_id) == $id ? 'selected' : '' }}>{{ $pname }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Aggiorna</button>
        <a href="{{ route('product-categories.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection
