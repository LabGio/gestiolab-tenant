@extends('layouts.app')

@section('content')
<div class="container-fluid px-3 px-md-4">
    @once
        <style>
            .ddt-signatures-page {
                max-width: 920px;
                margin: 0 auto;
            }

            .ddt-signatures-header {
                border: 1px solid #e5e7eb;
                border-radius: 1.25rem;
                padding: 1rem;
                background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
                box-shadow: 0 12px 32px rgba(15, 23, 42, 0.06);
            }

            .ddt-signatures-meta {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0.75rem;
            }

            .ddt-signatures-meta-card {
                border: 1px solid #e5e7eb;
                border-radius: 0.9rem;
                padding: 0.85rem 1rem;
                background: #fff;
            }

            .ddt-signatures-sticky-actions {
                position: sticky;
                bottom: 0;
                z-index: 5;
                margin-top: 1rem;
                padding: 0.85rem;
                border: 1px solid rgba(203, 213, 225, 0.9);
                border-radius: 1rem 1rem 0 0;
                background: rgba(255, 255, 255, 0.96);
                backdrop-filter: blur(8px);
                box-shadow: 0 -8px 24px rgba(15, 23, 42, 0.08);
            }

            .ddt-signatures-sticky-actions .btn {
                min-height: 48px;
                font-weight: 700;
            }

            @media (max-width: 767.98px) {
                .ddt-signatures-meta {
                    grid-template-columns: 1fr;
                }

                .ddt-signatures-header {
                    padding: 1rem 0.9rem;
                }
            }
        </style>
    @endonce

    @php
        $ship = $ddt->shippingAddress ?? null;
        $shipStreet = $ship ? trim(($ship->street ?? '') . (empty($ship->street_number) ? '' : ' ' . $ship->street_number)) : null;
        $shipCity = $ship ? trim(($ship->zip_code ?? '') . ' ' . ($ship->city ?? '')) : null;
        if ($ship && !empty($ship->province)) {
            $shipCity = trim(($shipCity ?? '') . ' (' . strtoupper((string) $ship->province) . ')');
        }
        $shipLine = $ship ? implode(' — ', array_values(array_filter([
            $ship->recipient_name ? (string) $ship->recipient_name : null,
            $shipStreet,
            $ship->additional_info ? (string) $ship->additional_info : null,
            $shipCity,
        ], fn ($value) => $value !== null && trim((string) $value) !== ''))) : null;
    @endphp

    <div class="ddt-signatures-page py-3 py-md-4">
        <div class="ddt-signatures-header mb-3 mb-md-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
                <div>
                    <span class="badge text-bg-primary mb-2">Pagina firme smartphone</span>
                    <h1 class="h3 mb-1">Firme DDT {{ $ddt->ddt_number ?: ('#' . $ddt->id) }}</h1>
                    <p class="text-muted mb-0">Pagina dedicata per raccolta firme rapida da telefono o tablet.</p>
                </div>
                <div class="d-grid gap-2 d-md-flex">
                    <a href="{{ route('ddts.show', $ddt) }}" class="btn btn-outline-secondary">Dettaglio DDT</a>
                    <a href="{{ route('ddts.edit', $ddt) }}" class="btn btn-outline-dark">Modifica completa</a>
                </div>
            </div>

            <div class="ddt-signatures-meta mt-3">
                <div class="ddt-signatures-meta-card">
                    <div class="text-muted small mb-1">Cliente</div>
                    <div class="fw-semibold">{{ optional($ddt->customer)->company_name ?: '-' }}</div>
                </div>
                <div class="ddt-signatures-meta-card">
                    <div class="text-muted small mb-1">Data DDT</div>
                    <div class="fw-semibold">{{ optional($ddt->ddt_date)->format('d/m/Y') ?: '-' }}</div>
                </div>
                <div class="ddt-signatures-meta-card" style="grid-column: 1 / -1;">
                    <div class="text-muted small mb-1">Indirizzo spedizione</div>
                    <div class="fw-semibold">{{ $shipLine ?: '-' }}</div>
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('ddts.signatures.update', $ddt) }}" id="ddtSignatureForm" data-unsaved-warning="true">
            @csrf
            @method('PUT')

            @include('ddts._signature_fields', ['ddt' => $ddt])

            <div class="ddt-signatures-sticky-actions">
                <div class="d-grid d-md-flex gap-2">
                    <a href="{{ route('ddts.show', $ddt) }}" class="btn btn-outline-secondary">Annulla</a>
                    <button type="submit" class="btn btn-primary flex-grow-1">Salva firme</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    window.DDT_DATA = {
        initialDriverSignaturePath: "{{ $ddt->driver_signature_path ? route('ddts.signature-image', ['ddt' => $ddt, 'kind' => 'driver']) : '' }}",
        initialRecipientSignaturePath: "{{ $ddt->recipient_signature_path ? route('ddts.signature-image', ['ddt' => $ddt, 'kind' => 'recipient']) : '' }}",
    };
    window.DDT_SIGNATURE_CONFIG = {
        formId: 'ddtSignatureForm',
    };
</script>

<script src="{{ asset('js/ddts-signatures.js') }}"></script>

@include('partials.unsaved_changes_warning')
@endsection
