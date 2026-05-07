<div class="row g-3">
    <div class="col-md-6">
        <label for="customer_id" class="form-label">Cliente</label>
        <select name="customer_id" id="customer_id" class="form-select @error('customer_id') is-invalid @enderror" required>
            <option value="">Seleziona cliente</option>
            @foreach($customers as $customer)
                <option value="{{ $customer->id }}" @selected((string) old('customer_id', $salesCase->customer_id) === (string) $customer->id)>{{ $customer->company_name }}</option>
            @endforeach
        </select>
        @error('customer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="agent_id" class="form-label">Agente assegnato</label>
        <select name="agent_id" id="agent_id" class="form-select @error('agent_id') is-invalid @enderror">
            <option value="">Non assegnato</option>
            @foreach($agents as $agent)
                <option value="{{ $agent->id }}" @selected((string) old('agent_id', $salesCase->agent_id) === (string) $agent->id)>{{ $agent->name }}</option>
            @endforeach
        </select>
        @error('agent_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-8">
        <label for="title" class="form-label">Oggetto richiesta</label>
        <input type="text" name="title" id="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $salesCase->title) }}" required>
        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4">
        <label for="product_id" class="form-label">Prodotto</label>
        <select name="product_id" id="product_id" class="form-select @error('product_id') is-invalid @enderror">
            <option value="">Nessuno</option>
            @foreach($products as $product)
                <option value="{{ $product->id }}" @selected((string) old('product_id', $salesCase->product_id) === (string) $product->id)>{{ $product->name }}</option>
            @endforeach
        </select>
        @error('product_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4">
        <label for="status" class="form-label">Stato</label>
        <select name="status" id="status" class="form-select @error('status') is-invalid @enderror" required>
            @foreach($statusLabels as $status => $label)
                <option value="{{ $status }}" @selected(old('status', $salesCase->status) === $status)>{{ $label }}</option>
            @endforeach
        </select>
        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4">
        <label for="priority" class="form-label">Priorita</label>
        <select name="priority" id="priority" class="form-select @error('priority') is-invalid @enderror" required>
            @foreach($priorities as $priority => $label)
                <option value="{{ $priority }}" @selected(old('priority', $salesCase->priority) === $priority)>{{ $label }}</option>
            @endforeach
        </select>
        @error('priority')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4">
        <label for="expected_value" class="form-label">Valore atteso</label>
        <input type="number" step="0.01" min="0" name="expected_value" id="expected_value" class="form-control @error('expected_value') is-invalid @enderror" value="{{ old('expected_value', $salesCase->expected_value) }}">
        @error('expected_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-12">
        <label for="description" class="form-label">Richiesta cliente</label>
        <textarea name="description" id="description" rows="3" class="form-control @error('description') is-invalid @enderror">{{ old('description', $salesCase->description) }}</textarea>
        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="internal_notes" class="form-label">Note amministrazione</label>
        <textarea name="internal_notes" id="internal_notes" rows="4" class="form-control @error('internal_notes') is-invalid @enderror">{{ old('internal_notes', $salesCase->internal_notes) }}</textarea>
        @error('internal_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6">
        <label for="agent_notes" class="form-label">Note agente</label>
        <textarea name="agent_notes" id="agent_notes" rows="4" class="form-control @error('agent_notes') is-invalid @enderror">{{ old('agent_notes', $salesCase->agent_notes) }}</textarea>
        @error('agent_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-12">
        <label for="result_reason" class="form-label">Motivazione stato</label>
        <input type="text" name="result_reason" id="result_reason" class="form-control @error('result_reason') is-invalid @enderror" value="{{ old('result_reason', $salesCase->result_reason) }}">
        @error('result_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

@once
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const customerSelect = document.getElementById('customer_id');

                if (!customerSelect || typeof TomSelect === 'undefined' || customerSelect.tomselect) {
                    return;
                }

                new TomSelect(customerSelect, {
                    create: false,
                    allowEmptyOption: true,
                    maxOptions: 1000,
                    placeholder: 'Seleziona cliente'
                });
            });
        </script>
    @endpush
@endonce
