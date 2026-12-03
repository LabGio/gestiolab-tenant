@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Nuovo DDT Carico</h1>

    <form method="POST" action="{{ route('inbound-ddts.store') }}" class="card card-body">
        @csrf

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label">Committente</label>
                <select name="principal_customer_id" class="form-control" required>
                    <option value="">Seleziona</option>
                    @foreach($principals as $principal)
                        <option value="{{ $principal->id }}" {{ old('principal_customer_id') == $principal->id ? 'selected' : '' }}>{{ $principal->company_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="document_number">Numero DDT committente</label>
                <input id="document_number" type="text" name="document_number" class="form-control" value="{{ old('document_number') }}" maxlength="255" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Data DDT committente</label>
                <input type="date" name="document_date" class="form-control" value="{{ old('document_date', now()->toDateString()) }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label">Note</label>
                <input type="text" name="notes" class="form-control" value="{{ old('notes') }}">
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0">Righe</h5>
            <button type="button" class="btn btn-outline-primary btn-sm" id="addRowBtn">Aggiungi riga</button>
        </div>

        <table class="table table-bordered" id="rowsTable">
            <thead>
                <tr>
                    <th>Articolo</th>
                    <th>Quantità</th>
                    <th>Lotto</th>
                    <th>Note riga</th>
                    <th></th>
                </tr>
            </thead>
            <tbody id="rowsBody"></tbody>
        </table>

        <div class="d-flex gap-2">
            <button class="btn btn-primary">Salva DDT Carico</button>
            <a href="{{ route('inbound-ddts.index') }}" class="btn btn-secondary">Annulla</a>
        </div>
    </form>
</div>

<script>
(function () {
    const products = @json($products->map(fn($p) => ['id' => $p->id, 'name' => $p->name])->values());
    const tbody = document.getElementById('rowsBody');
    const addBtn = document.getElementById('addRowBtn');
    let idx = 0;

    function productOptions() {
        return ['<option value="">Seleziona</option>']
            .concat(products.map(p => `<option value="${p.id}">${p.name}</option>`))
            .join('');
    }

    function addRow() {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><select name="rows[${idx}][product_id]" class="form-control" required>${productOptions()}</select></td>
            <td><input type="number" step="0.001" min="0.001" name="rows[${idx}][quantity]" class="form-control" required></td>
            <td><input type="text" name="rows[${idx}][batch]" class="form-control"></td>
            <td><input type="text" name="rows[${idx}][line_notes]" class="form-control"></td>
            <td><button type="button" class="btn btn-sm btn-outline-danger">X</button></td>
        `;
        tr.querySelector('button').addEventListener('click', () => tr.remove());
        tbody.appendChild(tr);
        idx++;
    }

    addBtn.addEventListener('click', addRow);
    addRow();
})();
</script>
@endsection
