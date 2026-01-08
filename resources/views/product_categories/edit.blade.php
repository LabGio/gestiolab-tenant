@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica Categoria</h1>
    <form action="{{ route('product-categories.update', $category) }}" method="POST">
        @csrf
        @method('PUT')
        <div class="form-group">
            <label for="name">Nome</label>
            <input type="text" class="form-control" id="name" name="name" value="{{ $category->name }}" required>
        </div>
        <div class="form-group">
            <label for="description">Descrizione</label>
            <textarea class="form-control" id="description" name="description">{{ $category->description }}</textarea>
        </div>
        <div class="form-group">
            <label for="parent_id">Parent</label>
            <select name="parent_id" id="parent_id" class="form-select">
                <option value="">-- Nessuno --</option>
                @foreach($parents as $id => $pname)
                    <option value="{{ $id }}" {{ $category->parent_id == $id ? 'selected' : '' }}>{{ $pname }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Aggiorna</button>
        <a href="{{ route('product-categories.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection
