@extends('layouts.app')

@section('title', 'Invia Fattura a FatturaPA')

@section('content')
<div class="container mx-auto px-4 py-8">
    <div class="mb-8">
        <a href="{{ route('invoices.index') }}" class="text-blue-600 hover:text-blue-900 text-sm">← Torna alle fatture</a>
        <h1 class="text-3xl font-bold text-gray-900 mt-2">Invia Fattura a FatturaPA</h1>
    </div>

    <div class="max-w-2xl">
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h2 class="text-xl font-bold text-gray-900 mb-4">Dettagli Fattura</h2>

            <div class="space-y-4">
                <div class="flex justify-between py-2 border-b">
                    <span class="font-medium text-gray-700">Numero:</span>
                    <span class="text-gray-900">{{ $invoice->invoice_number }}</span>
                </div>
                <div class="flex justify-between py-2 border-b">
                    <span class="font-medium text-gray-700">Data:</span>
                    <span class="text-gray-900">{{ $invoice->invoice_date->format('d/m/Y') }}</span>
                </div>
                <div class="flex justify-between py-2 border-b">
                    <span class="font-medium text-gray-700">Cliente:</span>
                    <span class="text-gray-900">{{ $invoice->customer->company_name }}</span>
                </div>
                <div class="flex justify-between py-2 border-b">
                    <span class="font-medium text-gray-700">Importo:</span>
                    <span class="text-gray-900">€ {{ number_format($invoice->total, 2, ',', '.') }}</span>
                </div>
                <div class="flex justify-between py-2">
                    <span class="font-medium text-gray-700">Numero articoli:</span>
                    <span class="text-gray-900">{{ $invoice->items->count() }}</span>
                </div>
            </div>
        </div>

        <div class="bg-blue-50 border-l-4 border-blue-400 p-6 mb-6">
            <h3 class="text-lg font-bold text-blue-900 mb-2">Informazioni</h3>
            <ul class="text-blue-800 space-y-2 text-sm">
                <li>✓ La fattura verrà convertita nel formato XML standard FatturaPA</li>
                <li>✓ Sarà trasmessa all'SDI (Sistema di Interscambio)</li>
                <li>✓ Riceverai notifiche dello stato di trasmissione</li>
                <li>✓ Il file XML sarà archiviato nel sistema</li>
            </ul>
        </div>

        <form action="{{ route('fatturapa.send', $invoice) }}" method="POST" class="space-y-4">
            @csrf

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
                    <h3 class="text-red-900 font-bold mb-2">Errori:</h3>
                    <ul class="text-red-700 text-sm list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="flex gap-4">
                <button type="submit" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-4 rounded-lg transition duration-150">
                    Invia a FatturaPA
                </button>
                <a href="{{ route('invoices.show', $invoice) }}" class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-900 font-bold py-3 px-4 rounded-lg text-center transition duration-150">
                    Annulla
                </a>
            </div>
        </form>

        <div class="mt-8 bg-gray-50 rounded-lg p-6">
            <h3 class="font-bold text-gray-900 mb-3">Articoli della Fattura</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="px-4 py-2 text-left text-sm font-medium text-gray-700">Articolo</th>
                            <th class="px-4 py-2 text-right text-sm font-medium text-gray-700">Qtà</th>
                            <th class="px-4 py-2 text-right text-sm font-medium text-gray-700">Prezzo</th>
                            <th class="px-4 py-2 text-right text-sm font-medium text-gray-700">Subtotale</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invoice->items as $item)
                            <tr class="border-b">
                                <td class="px-4 py-2 text-sm text-gray-900">{{ $item->product_name ?? $item->product->name }}</td>
                                <td class="px-4 py-2 text-right text-sm text-gray-600">{{ $item->quantity }}</td>
                                <td class="px-4 py-2 text-right text-sm text-gray-600">€ {{ number_format($item->price, 2, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right text-sm text-gray-900 font-medium">€ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
