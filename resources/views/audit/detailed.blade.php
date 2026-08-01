@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h4 mb-0"><i class="bi bi-journal-text"></i> Log Dettagliato</h1>

        <div class="d-flex align-items-center" style="gap: .5rem;">
            <a href="{{ route('audit.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> Torna al Log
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
            <a href="{{ route('audit.detailed') }}" class="alert-link">Rimuovi filtri</a>
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 170px;">Quando</th>
                            <th style="width: 90px;">Livello</th>
                            <th style="width: 180px;">Chi</th>
                            <th style="width: 300px;">Cosa</th>
                            <th>Dettagli</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td class="text-nowrap">
                                    {{ optional($log->created_at)?->setTimezone(config('app.display_timezone', config('app.timezone')))?->format('d/m/Y H:i:s') ?? $log->created_at }}
                                </td>
                                <td class="text-nowrap">
                                    <span class="badge text-bg-secondary">{{ $log->level }}</span>
                                </td>
                                <td>
                                    @php
                                        $actor = is_array($log->context) ? ($log->context['actor'] ?? null) : null;
                                        $actorType = $log->actor_type ?? ($actor['type'] ?? null);
                                        $actorId = $log->actor_id ?? ($actor['id'] ?? null);
                                        $actorEmail = $log->actor_email ?? ($actor['email'] ?? null);
                                        $actorTypeLabel = is_string($actorType) ? class_basename($actorType) : 'n/a';
                                    @endphp
                                    <div class="small">
                                        <div><strong>{{ $actorTypeLabel }}</strong>@if($actorId) #{{ $actorId }}@endif</div>
                                        @if($actorEmail)
                                            <div class="text-muted">{{ $actorEmail }}</div>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @php
                                        $model = is_array($log->context) ? ($log->context['model'] ?? null) : null;
                                        $modelType = $log->model_type ?? ($model['type'] ?? null);
                                        $modelId = $log->model_id ?? ($model['id'] ?? null);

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

                                    <div class="small">
                                        <div><strong>{{ $description }}</strong></div>
                                        @if($log->message && $log->message !== $description)
                                            <div class="text-muted">{{ $log->message }}</div>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @php
                                        $ctx = $log->context;
                                    @endphp
                                    @if(is_array($ctx) && !empty($ctx))
                                        <details class="small">
                                            <summary class="text-muted">Mostra</summary>
                                            <pre class="mb-0" style="white-space: pre-wrap;">{{ json_encode($ctx, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                        </details>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-4 text-center text-muted">Nessun log disponibile.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card-footer bg-white">
            {{ $logs->links('vendor.pagination.bootstrap-5') }}
        </div>
    </div>
</div>
@endsection
