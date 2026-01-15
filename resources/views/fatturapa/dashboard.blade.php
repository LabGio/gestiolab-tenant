@extends('layouts.app')

@section('title', 'FatturaPA - Dashboard')

@section('content')
<div class="container mx-auto px-4 py-8">
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-900 mb-2">FatturaPA</h1>
        <p class="text-gray-600">Gestione della fatturazione elettronica</p>
    </div>

    <!-- Statistiche -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-600 text-sm font-medium">Bozze</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $stats['draft'] }}</p>
                </div>
                <div class="text-3xl text-yellow-400">📝</div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-600 text-sm font-medium">Inviate</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $stats['sent'] }}</p>
                </div>
                <div class="text-3xl text-blue-400">📤</div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-600 text-sm font-medium">Accettate</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $stats['accepted'] }}</p>
                </div>
                <div class="text-3xl text-green-400">✅</div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-600 text-sm font-medium">Rifiutate</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $stats['rejected'] }}</p>
                </div>
                <div class="text-3xl text-red-400">❌</div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-gray-600 text-sm font-medium">Notifiche in Sospeso</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $stats['pending_notifications'] }}</p>
                </div>
                <div class="text-3xl text-orange-400">⏳</div>
            </div>
        </div>
    </div>

    <!-- Fatture recenti -->
    <div class="bg-white rounded-lg shadow p-6 mb-8">
        <h2 class="text-xl font-bold text-gray-900 mb-4">Fatture Recenti Inviate</h2>

        @if($recentInvoices->count())
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Numero</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Cliente</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Data</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Azioni</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach($recentInvoices as $invoice)
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                    {{ $invoice->invoice_number }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                    {{ $invoice->customer->company_name ?? 'N/A' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                    {{ $invoice->fatturapa_sent_at?->format('d/m/Y H:i') }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold @switch($invoice->fatturapa_status)
                                        @case('sent') bg-blue-100 text-blue-800 @break
                                        @case('accepted') bg-green-100 text-green-800 @break
                                        @case('rejected') bg-red-100 text-red-800 @break
                                        @case('notified') bg-indigo-100 text-indigo-800 @break
                                        @default bg-gray-100 text-gray-800
                                    @endswitch">
                                        {{ ucfirst($invoice->fatturapa_status) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <a href="{{ route('fatturapa.show', $invoice) }}" class="text-blue-600 hover:text-blue-900">Dettagli</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-gray-600 text-center py-8">Nessuna fattura inviata ancora</p>
        @endif
    </div>

    <!-- Notifiche in sospeso -->
    @if($pendingNotifications->count())
        <div class="bg-white rounded-lg shadow p-6">
            <h2 class="text-xl font-bold text-gray-900 mb-4">Notifiche in Sospeso</h2>

            <div class="space-y-2">
                @foreach($pendingNotifications as $notification)
                    <div class="flex items-center justify-between p-4 bg-gray-50 rounded">
                        <div>
                            <p class="font-medium text-gray-900">{{ $notification->description }}</p>
                            <p class="text-sm text-gray-600">
                                @if($notification->invoice)
                                    Fattura: {{ $notification->invoice->invoice_number }}
                                @endif
                            </p>
                        </div>
                        <a href="{{ route('fatturapa.notification-detail', $notification) }}" class="text-blue-600 hover:text-blue-900">Vedi</a>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Link veloci -->
    <div class="mt-8 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('invoices.index') }}" class="bg-blue-50 hover:bg-blue-100 rounded-lg shadow p-4 text-center">
            <p class="text-2xl mb-2">📋</p>
            <p class="font-medium text-blue-900">Tutte le Fatture</p>
        </a>

        <a href="{{ route('fatturapa.list') }}" class="bg-green-50 hover:bg-green-100 rounded-lg shadow p-4 text-center">
            <p class="text-2xl mb-2">✅</p>
            <p class="font-medium text-green-900">Fatture Inviate</p>
        </a>

        <a href="{{ route('passive-invoices.dashboard') }}" class="bg-orange-50 hover:bg-orange-100 rounded-lg shadow p-4 text-center">
            <p class="text-2xl mb-2">📥</p>
            <p class="font-medium text-orange-900">Fatture Ricevute</p>
        </a>

        <a href="{{ route('fatturapa.notifications') }}" class="bg-purple-50 hover:bg-purple-100 rounded-lg shadow p-4 text-center">
            <p class="text-2xl mb-2">🔔</p>
            <p class="font-medium text-purple-900">Notifiche</p>
        </a>
    </div>
</div>
@endsection
