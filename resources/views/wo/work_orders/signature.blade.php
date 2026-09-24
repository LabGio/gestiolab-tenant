@extends('wo.layouts.app')

@section('content')
@php
    $sigUrl = $workOrder->signature?->signature_path
        ? route('wo.work-orders.signature-image', $workOrder) . '?v=' . ($workOrder->signature->updated_at?->timestamp ?? time())
        : null;
@endphp

<div class="wo-page-intro mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
        <div>
            <div class="wo-kicker mb-2">Raccolta firma</div>
            <h1 class="h3 mb-1">Firma cliente</h1>
            <div class="fw-semibold">WorkOrder #{{ $workOrder->id }} · {{ $workOrder->context_type_label }} {{ $workOrder->context_reference }}</div>
            @if($workOrder->context_title)
                <div class="wo-muted mt-2">{{ $workOrder->context_title }}</div>
            @endif
        </div>
        <a href="{{ route('wo.work-orders.show', $workOrder) }}" class="btn btn-outline-secondary btn-sm">Indietro alla gestione</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="wo-card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <div class="wo-kicker mb-1">Firma digitale</div>
                        <h2 class="h5 mb-0">Acquisizione cliente</h2>
                    </div>
                    <span class="wo-chip">Le ore in bozza restano salvate</span>
                </div>

                <form method="POST" action="{{ route('wo.work-orders.signature.store', $workOrder) }}" id="sigForm">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label wo-form-label">Nome firmatario</label>
                        <input type="text" name="signed_by_name" class="form-control" value="{{ old('signed_by_name') }}" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label wo-form-label">Firma con dito o pennino</label>
                        <div class="wo-canvas-wrap" style="touch-action: none;">
                            <canvas id="sigCanvas" style="width: 100%; height: 260px; display:block;"></canvas>
                        </div>
                        <input type="hidden" name="signature_data" id="signature_data">
                        <div class="form-text">Se la firma è vuota, il salvataggio viene rifiutato.</div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary" id="clearBtn">Pulisci</button>
                        <button type="submit" class="btn btn-primary flex-grow-1">Salva firma</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="wo-card mb-3">
            <div class="card-body">
                <div class="wo-kicker mb-1">Suggerimento</div>
                <h2 class="h5 mb-3">Prima di salvare</h2>
                <div class="wo-muted">
                    Controlla il nome del firmatario e fai firmare nell'area bianca. Tornando alla gestione ritroverai la bozza delle ore già inserita.
                </div>
            </div>
        </div>

        <div class="wo-card">
            <div class="card-body">
                <div class="wo-kicker mb-1">Ultima firma</div>
                <h2 class="h5 mb-3">Anteprima</h2>
                @if($sigUrl)
                    <div class="wo-muted small mb-2">La firma attuale verrà sovrascritta se ne salvi una nuova.</div>
                    <img src="{{ $sigUrl }}" alt="Firma" class="img-fluid rounded-4 border">
                @else
                    <div class="wo-muted">Nessuna firma presente per questa WorkOrder.</div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const canvas = document.getElementById('sigCanvas');
    const clearBtn = document.getElementById('clearBtn');
    const form = document.getElementById('sigForm');
    const hidden = document.getElementById('signature_data');

    const ctx = canvas.getContext('2d');
    let drawing = false;
    let hasInk = false;

    function resizeCanvas() {
        const rect = canvas.getBoundingClientRect();
        const ratio = window.devicePixelRatio || 1;
        canvas.width = Math.floor(rect.width * ratio);
        canvas.height = Math.floor(rect.height * ratio);
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.scale(ratio, ratio);
        ctx.lineWidth = 2.5;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#111';
    }

    function getPos(evt) {
        const rect = canvas.getBoundingClientRect();
        const clientX = evt.touches ? evt.touches[0].clientX : evt.clientX;
        const clientY = evt.touches ? evt.touches[0].clientY : evt.clientY;
        return { x: clientX - rect.left, y: clientY - rect.top };
    }

    function start(evt) {
        evt.preventDefault();
        drawing = true;
        const p = getPos(evt);
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
    }

    function move(evt) {
        if (!drawing) return;
        evt.preventDefault();
        const p = getPos(evt);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
        hasInk = true;
    }

    function end(evt) {
        if (!drawing) return;
        evt.preventDefault();
        drawing = false;
    }

    function clear() {
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        const ratio = window.devicePixelRatio || 1;
        ctx.scale(ratio, ratio);
        hasInk = false;
    }

    window.addEventListener('resize', function() {
        // Keep simple: don't preserve previous strokes on resize
        resizeCanvas();
    });

    canvas.addEventListener('mousedown', start);
    canvas.addEventListener('mousemove', move);
    canvas.addEventListener('mouseup', end);
    canvas.addEventListener('mouseleave', end);

    canvas.addEventListener('touchstart', start, { passive: false });
    canvas.addEventListener('touchmove', move, { passive: false });
    canvas.addEventListener('touchend', end, { passive: false });

    clearBtn.addEventListener('click', function() {
        clear();
    });

    form.addEventListener('submit', function(e) {
        if (!hasInk) {
            e.preventDefault();
            alert('Firma vuota: per favore firma prima di salvare.');
            return;
        }
        hidden.value = canvas.toDataURL('image/png');
    });

    // initial
    resizeCanvas();
})();
</script>
@endsection
