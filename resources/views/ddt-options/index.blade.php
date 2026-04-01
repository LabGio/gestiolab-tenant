@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1>Opzioni DDT</h1>
    </div>

    @foreach($sections as $section)
        <div class="card shadow-sm mb-4">
            <div class="card-header"><strong>{{ $section['title'] }}</strong></div>
            <div class="card-body">
                <form method="POST" action="{{ route('ddt-options.store', ['type' => $section['type']]) }}" class="row g-2 align-items-end mb-3">
                    @csrf
                    <div class="col-md-3">
                        <input type="text" name="name" class="form-control" placeholder="Nuova voce" required>
                    </div>
                    <div class="col-md-2">
                        <input type="number" min="0" name="sort_order" class="form-control" placeholder="Ordine" value="0">
                    </div>
                    <div class="col-md-2 d-flex align-items-center">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active_{{ $section['type'] }}" checked>
                            <label class="form-check-label" for="is_active_{{ $section['type'] }}">Attiva</label>
                        </div>
                    </div>
                    <div class="col-md-2 d-flex align-items-center">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_default" value="1" id="is_default_{{ $section['type'] }}">
                            <label class="form-check-label" for="is_default_{{ $section['type'] }}">Predefinita</label>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-primary w-100">Aggiungi</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 60px;">ID</th>
                                <th>Nome</th>
                                <th style="width: 110px;">Ordine</th>
                                <th style="width: 110px;">Stato</th>
                                <th style="width: 120px;">Default</th>
                                <th style="width: 210px;" class="text-end">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($section['items'] as $item)
                                <tr>
                                    <td>{{ $item->id }}</td>
                                    <td>
                                        <form method="POST" action="{{ route('ddt-options.update', ['type' => $section['type'], 'id' => $item->id]) }}" class="row g-2 align-items-center">
                                            @csrf
                                            @method('PUT')
                                            <div class="col-md-4">
                                                <input type="text" name="name" class="form-control form-control-sm" value="{{ $item->name }}" required>
                                            </div>
                                            <div class="col-md-2">
                                                <input type="number" min="0" name="sort_order" class="form-control form-control-sm" value="{{ $item->sort_order ?? 0 }}">
                                            </div>
                                            <div class="col-md-2 d-flex align-items-center">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="active_{{ $section['type'] }}_{{ $item->id }}" {{ $item->is_active ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="active_{{ $section['type'] }}_{{ $item->id }}">Attiva</label>
                                                </div>
                                            </div>
                                            <div class="col-md-2 d-flex align-items-center">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="is_default" value="1" id="default_{{ $section['type'] }}_{{ $item->id }}" {{ $item->is_default ? 'checked' : '' }}>
                                                    <label class="form-check-label" for="default_{{ $section['type'] }}_{{ $item->id }}">Default</label>
                                                </div>
                                            </div>
                                            <div class="col-md-2 text-end">
                                                <button class="btn btn-sm btn-outline-primary">Salva</button>
                                            </div>
                                        </form>
                                    </td>
                                    <td>{{ $item->sort_order ?? 0 }}</td>
                                    <td>{{ $item->is_active ? 'Attiva' : 'Non attiva' }}</td>
                                    <td>{{ $item->is_default ? 'Sì' : 'No' }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('ddt-options.destroy', ['type' => $section['type'], 'id' => $item->id]) }}" class="d-inline" onsubmit="return confirm('Eliminare questa voce?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger">Elimina</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted">Nessuna voce configurata.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endforeach
</div>
@endsection
