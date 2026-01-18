@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Modifica DDT</h1>

    <form method="POST" action="{{ route('ddts.update', $ddt) }}">
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label class="form-label">Cliente</label>
            <select name="customer_name" class="form-control" required>
                <option value="">-- Seleziona un cliente --</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->company_name }}" {{ (old('customer_name', optional($ddt->customer)->company_name) == $customer->company_name) ? 'selected' : '' }}>{{ $customer->company_name }}</option>
                @endforeach
            </select>
        </div>

        <div class="form-group" id="ddtNumberGroup">
            <label>Numero DDT</label>
            <div id="predictedDisplay">
                <input type="text" class="form-control" id="predictedDdtInput" name="ddt_number" value="{{ old('ddt_number', $ddt->ddt_number ?? $nextDdtNumber ?? '') }}" readonly>
            </div>
            <div id="predictedSelectContainer" style="display:none">
                <select id="predictedDdtSelect" name="ddt_number" class="form-control"></select>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Data</label>
            <input type="text" id="ddt_date" name="ddt_date" class="form-control" value="{{ old('ddt_date', $ddt->ddt_date ?? now()->format('Y-m-d')) }}" required>
        </div>



        <div class="mb-3">
            <label class="form-label">Stato</label>
            <select class="form-control" id="status" name="status" required>
                @php
                    $ddtStatuses = [
                        'draft' => 'Bozza',
                        'sent' => 'Inviato',
                        'delivered' => 'Consegnato',
                    ];
                    $currentDdtStatus = old('status', $ddt->status ?? 'draft');
                @endphp
                @if($currentDdtStatus && !array_key_exists($currentDdtStatus, $ddtStatuses))
                    <option value="{{ $currentDdtStatus }}" selected>{{ $currentDdtStatus }}</option>
                @endif
                @foreach($ddtStatuses as $code => $label)
                    <option value="{{ $code }}" {{ $currentDdtStatus == $code ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Note</label>
            <textarea name="notes" class="form-control">{{ old('notes', $ddt->notes ?? '') }}</textarea>
        </div>

        <div class="mb-3">
                <div id="total_display" class="form-text" style="font-size:1.15rem;font-weight:700;color:#000;margin-top:.25rem;text-align:right;" aria-live="polite">€ {{ number_format(old('total', $ddt->total ?? 0), 2, ',', '.') }}</div>
                <div id="total_with_vat_display" class="form-text" style="font-size:1.15rem;font-weight:600;color:#333;margin-top:.15rem;text-align:right;" aria-live="polite">€ {{ number_format(old('total_with_vat', isset($ddt) ? $ddt->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) : 0), 2, ',', '.') }}</div>
            </div>
            <input type="hidden" step="0.01" class="form-control" id="total" name="total" value="{{ old('total', $ddt->total ?? '') }}" readonly>
            <input type="hidden" step="0.01" class="form-control" id="total_with_vat" name="total_with_vat" value="{{ old('total_with_vat', isset($ddt) ? $ddt->items->sum(fn($it) => ($it->subtotal * (1 + (($it->vat_rate ?? 22.00)/100)))) : 0) }}" readonly>

        <h3>Elementi DDT</h3>
        <table class="table table-bordered" id="itemsTable">
            <thead>
                <tr>
                    <th>Prodotto</th>
                    <th>Quantità</th>
                    <th>Prezzo</th>
                    <th>IVA (%)</th>
                    <th>Subtotale</th>
                    <th>Subtotale (con IVA)</th>
                    <th>Azioni</th>
                </tr>
            </thead>
            <tbody id="itemsBody">
                @if(isset($ddt) && $ddt->items->count())
                    @foreach($ddt->items as $i => $item)
                        <tr>
                            <td>
                                <input type="text" class="form-control" name="items[{{ $i }}][product_name]" list="products" value="{{ old('items.'.$i.'.product_name', optional($item->product)->name ?? '') }}" required>
                            </td>
                            <td><input type="number" class="form-control" name="items[{{ $i }}][quantity]" value="{{ old('items.'.$i.'.quantity', $item->quantity) }}" required></td>
                            <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][price]" value="{{ old('items.'.$i.'.price', $item->price) }}" required></td>
                            <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][vat_rate]" value="{{ old('items.'.$i.'.vat_rate', $item->vat_rate ?? 22.00) }}"></td>
                            <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal]" value="{{ old('items.'.$i.'.subtotal', $item->subtotal) }}" required readonly></td>
                            <td><input type="number" step="0.01" class="form-control" name="items[{{ $i }}][subtotal_with_vat]" value="{{ old('items.'.$i.'.subtotal_with_vat', round(($item->subtotal ?? 0) * (1 + (($item->vat_rate ?? 22.00) / 100)), 2)) }}" readonly></td>
                            <td><button type="button" class="btn btn-danger btn-sm" onclick="this.closest('tr').remove(); window.updateDdtTotal && window.updateDdtTotal();">Rimuovi</button></td>
                        </tr>
                    @endforeach
                @else
                    <!-- Items will be added here -->
                @endif
            </tbody>
        </table>

        <datalist id="products">
            @foreach($products as $product)
                <option value="{{ $product->name }}">
            @endforeach
        </datalist>
        <datalist id="customers">
            @foreach($customers as $customer)
                <option value="{{ $customer->company_name }}">
            @endforeach
        </datalist>
        <button type="button" class="btn btn-secondary" id="addItemBtn">Aggiungi Elemento</button>

        <br><br>

        <button class="btn btn-primary">Aggiorna</button>
        <a href="{{ route('ddts.index') }}" class="btn btn-secondary">Annulla</a>
    </form>
</div>
    @include('ddts._form_scripts')

@endsection
