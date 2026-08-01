@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1><i class="bi bi-journal-text"></i> Audit log</h1>

        <div class="d-flex align-items-center" style="gap: .5rem;">
            <a href="{{ route('audit.detailed') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-list"></i> Log Dettagliato
            </a>

            <form method="POST" action="{{ route('audit.destroy_all') }}" onsubmit="return confirm('Vuoi davvero svuotare TUTTO l\'audit log?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-trash3"></i> Svuota tutto
                </button>
            </form>
        </div>
    </div>

    @if(request('model_type') || request('actor_type') || request('work_order_id'))
        <div class="alert alert-info py-2">
            Filtri attivi:
            modello {{ request('model_type') ?: 'tutti' }},
            attore {{ request('actor_type') ?: 'tutti' }},
            WorkOrder {{ request('work_order_id') ?: 'tutte' }}.
            <a href="{{ route('audit.index') }}" class="alert-link">Rimuovi filtri</a>
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 170px;">Quando</th>
                            <th style="width: 240px;">Chi</th>
                            <th>Cosa</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td class="text-nowrap">
                                    {{ optional($log->created_at)?->setTimezone(config('app.display_timezone', config('app.timezone')))?->format('Y-m-d H:i:s') ?? $log->created_at }}
                                </td>
                                <td>
                                    @php
                                        $email = $log->actor_email;
                                        if (!$email && is_array($log->context)) {
                                            $email = data_get($log->context, 'actor.email');
                                        }
                                    @endphp
                                    <span class="small">{{ $email ?? 'n/a' }}</span>
                                </td>
                                <td>
                                    @php
                                        $modelType = $log->model_type;
                                        $modelId = $log->model_id;

                                        $action = null;
                                        if (is_string($log->message) && str_starts_with($log->message, 'db.model.')) {
                                            $action = substr($log->message, strlen('db.model.'));
                                        }

                                        $typeKey = is_string($modelType) ? class_basename($modelType) : null;
                                        $typeLabel = match ($typeKey) {
                                            'Ddt' => 'DDT',
                                            'Invoice' => 'Fattura',
                                            'Order' => 'Ordine',
                                            'Quote' => 'Preventivo',
                                            'WorkOrderTimeEntry' => 'Registrazione ore WO',
                                            'DdtItem' => 'DdtRiga',
                                            'InvoiceItem' => 'FatturaRiga',
                                            'OrderItem' => 'OrdineRiga',
                                            'QuoteItem' => 'PreventivoRiga',
                                            'Customer' => 'Cliente',
                                            'Product' => 'Prodotto',
                                            'ProductCategory' => 'Categoria',
                                            'Address' => 'Indirizzo',
                                            'CustomerContact' => 'Contatto',
                                            'Contact' => 'Contatto',
                                            'ReceivedInvoice' => 'Fattura Ricevuta',
                                            'User' => 'Utente',
                                            default => ($typeKey ?: 'Elemento'),
                                        };

                                        $actionLabel = match ($action) {
                                            'created' => 'Creato',
                                            'updated' => 'Aggiornato',
                                            'deleted' => 'Eliminato',
                                            'restored' => 'Ripristinato',
                                            default => null,
                                        };

                                        $docNumber = null;
                                        if ($modelType && $modelId && isset($numbers[$modelType]) && is_array($numbers[$modelType])) {
                                            $docNumber = $numbers[$modelType][(int) $modelId] ?? null;
                                        }

                                        if ($actionLabel) {
                                            if ($docNumber) {
                                                $description = $actionLabel . ' ' . $typeLabel . ' ' . $docNumber;
                                            } elseif ($modelId) {
                                                $description = $actionLabel . ' ' . $typeLabel . ' id ' . $modelId;
                                            } else {
                                                $description = $actionLabel . ' ' . $typeLabel;
                                            }
                                        } else {
                                            $description = $log->message;
                                        }
                                    @endphp

                                    <span class="small"><strong>{{ $description }}</strong></span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="p-4 text-center text-muted">Nessun log disponibile.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if(method_exists($logs, 'links'))
            <div class="card-footer">
                {{ $logs->links('vendor.pagination.bootstrap-5') }}
            </div>
        @endif
    </div>
</div>
@endsection
