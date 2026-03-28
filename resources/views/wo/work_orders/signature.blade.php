@extends('wo.layouts.app')

@section('content')
<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h1 class="h4 mb-1">Firma cliente</h1>
        <div class="text-muted">WorkOrder #{{ $workOrder->id }} — {{ $workOrder->context_type_label }} {{ $workOrder->context_reference }}</div>
        @if($workOrder->context_title)
            <div class="text-muted small">{{ $workOrder->context_title }}</div>
        @endif
    </div>
    <a href="{{ route('wo.work-orders.show', $workOrder) }}" class="btn btn-outline-secondary btn-sm">Indietro</a>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ route('wo.work-orders.signature.store', $workOrder) }}" id="sigForm">
            @csrf

            <div class="mb-3">
                <label class="form-label">Nome firmatario</label>
                <input type="text" name="signed_by_name" class="form-control" value="{{ old('signed_by_name') }}" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Firma (usa dito o pennino)</label>
                <div class="border rounded bg-white" style="touch-action: none;">
                    <canvas id="sigCanvas" style="width: 100%; height: 220px; display:block;"></canvas>
                </div>
                <input type="hidden" name="signature_data" id="signature_data">
                <div class="form-text">Se la firma è vuota, verrà rifiutata.</div>
            </div>

            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary" id="clearBtn">Pulisci</button>
                <button type="submit" class="btn btn-primary flex-grow-1">Salva firma</button>
            </div>
        </form>

        @if($workOrder->signature)
            @php
                $sigUrl = $workOrder->signature->signature_path ? asset('storage/'.ltrim($workOrder->signature->signature_path,'/')) : null;
            @endphp
            @if($sigUrl)
                <div class="mt-3">
                    <div class="text-muted small">Firma già presente (verrà sovrascritta salvando una nuova firma):</div>
                    <img src="{{ $sigUrl }}" alt="Firma" class="img-fluid" style="max-height:160px; border:1px solid #eee;">
                </div>
            @endif
        @endif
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
