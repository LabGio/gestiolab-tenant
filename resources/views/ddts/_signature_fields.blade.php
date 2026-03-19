@once
    <style>
        .ddt-signature-section {
            margin-top: 1.5rem;
        }

        .ddt-signature-card {
            border: 1px solid #dee2e6;
            border-radius: 1rem;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
        }

        .ddt-signature-pad {
            border: 2px dashed #cbd5e1;
            border-radius: 0.85rem;
            background: #fff;
            overflow: hidden;
            touch-action: none;
        }

        .ddt-signature-pad canvas {
            width: 100%;
            height: 220px;
            display: block;
            background-image:
                linear-gradient(to bottom, rgba(148, 163, 184, 0.14) 1px, transparent 1px);
            background-size: 100% 40px;
        }

        .ddt-signature-preview {
            max-height: 64px;
            border: 1px solid #dbe3ee;
            border-radius: 0.75rem;
            background: #fff;
            padding: 0.25rem;
        }

        .ddt-signature-actions .btn {
            min-height: 44px;
            font-weight: 600;
        }

        @media (min-width: 768px) {
            .ddt-signature-pad canvas {
                height: 180px;
            }
        }
    </style>
@endonce

<div class="ddt-signature-section">
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
        <div>
            <h3 class="h5 mb-1">Firme</h3>
            <p class="text-muted mb-0 small">Sezione dedicata alle firme, ottimizzata per uso da smartphone.</p>
        </div>
        <span class="badge text-bg-light border align-self-start align-self-sm-center">Touch friendly</span>
    </div>

    <div class="row g-3 g-lg-4">
        <div class="col-12 col-lg-6">
            <div class="ddt-signature-card p-3 p-sm-4 h-100">
                <label for="driver_signature" class="form-label fw-semibold mb-2">Firma conducente</label>
                <input
                    type="text"
                    id="driver_signature"
                    name="driver_signature"
                    class="form-control form-control-lg mb-3"
                    value="{{ old('driver_signature', isset($ddt) ? $ddt->driver_signature : '') }}"
                    placeholder="Nome firmatario conducente"
                >

                <div class="ddt-signature-pad" data-signature-role="driver">
                    <canvas id="driver_signature_canvas"></canvas>
                </div>

                <input type="hidden" name="driver_signature_data" id="driver_signature_data" value="{{ old('driver_signature_data') }}">
                <input type="hidden" name="driver_signature_clear" id="driver_signature_clear" value="0">

                <div class="d-grid d-sm-flex gap-2 mt-3 ddt-signature-actions align-items-sm-center">
                    <button type="button" class="btn btn-outline-secondary" id="driver_signature_clear_btn">Pulisci firma</button>
                    @php($driverSignaturePath = isset($ddt) ? $ddt->driver_signature_path : null)
                    @if(!empty($driverSignaturePath))
                        <img src="{{ route('ddts.signature-image', ['ddt' => $ddt, 'kind' => 'driver']) }}" alt="Firma conducente" id="driver_signature_preview" class="ddt-signature-preview ms-sm-auto">
                    @else
                        <img src="" alt="Firma conducente" id="driver_signature_preview" class="ddt-signature-preview ms-sm-auto" style="display:none;">
                    @endif
                </div>

                <div class="form-text mt-2">Firma con dito o pennino nell'area sopra.</div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="ddt-signature-card p-3 p-sm-4 h-100">
                <label for="recipient_signature" class="form-label fw-semibold mb-2">Firma destinatario</label>
                <input
                    type="text"
                    id="recipient_signature"
                    name="recipient_signature"
                    class="form-control form-control-lg mb-3"
                    value="{{ old('recipient_signature', isset($ddt) ? $ddt->recipient_signature : '') }}"
                    placeholder="Nome firmatario destinatario"
                >

                <div class="ddt-signature-pad" data-signature-role="recipient">
                    <canvas id="recipient_signature_canvas"></canvas>
                </div>

                <input type="hidden" name="recipient_signature_data" id="recipient_signature_data" value="{{ old('recipient_signature_data') }}">
                <input type="hidden" name="recipient_signature_clear" id="recipient_signature_clear" value="0">

                <div class="d-grid d-sm-flex gap-2 mt-3 ddt-signature-actions align-items-sm-center">
                    <button type="button" class="btn btn-outline-secondary" id="recipient_signature_clear_btn">Pulisci firma</button>
                    @php($recipientSignaturePath = isset($ddt) ? $ddt->recipient_signature_path : null)
                    @if(!empty($recipientSignaturePath))
                        <img src="{{ route('ddts.signature-image', ['ddt' => $ddt, 'kind' => 'recipient']) }}" alt="Firma destinatario" id="recipient_signature_preview" class="ddt-signature-preview ms-sm-auto">
                    @else
                        <img src="" alt="Firma destinatario" id="recipient_signature_preview" class="ddt-signature-preview ms-sm-auto" style="display:none;">
                    @endif
                </div>

                <div class="form-text mt-2">Firma con dito o pennino nell'area sopra.</div>
            </div>
        </div>
    </div>
</div>
