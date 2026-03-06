@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuova Categoria</h1>
    <form action="{{ route('product-categories.store') }}" method="POST">
        @csrf
        <div class="form-group">
            <label for="name">Nome</label>
            <input type="text" class="form-control" id="name" name="name" required>
        </div>
        <div class="form-group">
            <label for="description">Descrizione</label>
            <textarea class="form-control" id="description" name="description"></textarea>
        </div>
        <div class="form-group">
            <label for="parent_id">Categoria padre</label>
            <select name="parent_id" id="parent_id" class="form-select">
                <option value="">-- Nessuna categoria padre --</option>
                @foreach($parents as $id => $pname)
                    <option value="{{ $id }}">{{ $pname }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="{{ route('product-categories.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
@endsection
