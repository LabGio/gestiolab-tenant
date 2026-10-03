@extends('wo.layouts.app')

@section('content')
<div class="wo-page-intro mb-4">
    <div class="d-flex justify-content-between gap-3 align-items-start">
        <div>
            <div class="wo-kicker mb-2">Consegna DDT</div>
            <h1 class="h3 mb-1">Firma destinatario</h1>
            <div class="fw-semibold">{{ $ddt->ddt_number ?: ('DDT #' . $ddt->id) }}</div>
        </div>
        <a href="{{ route('wo.work-orders.ddts.edit', [$workOrder, $ddt]) }}" class="btn btn-outline-secondary btn-sm">Indietro</a>
    </div>
</div>

<div class="wo-card">
    <div class="card-body">
        <form method="POST" action="{{ route('wo.work-orders.ddts.signature.store', [$workOrder, $ddt]) }}" id="recipientSignatureForm">
            @csrf
            <div class="mb-3">
                <label class="form-label wo-form-label">Nome destinatario</label>
                <input class="form-control" name="recipient_signature" value="{{ old('recipient_signature', $ddt->recipient_signature) }}" required>
            </div>
            <div class="mb-3">
                <label class="form-label wo-form-label">Firma con dito o pennino</label>
                <div class="wo-canvas-wrap" style="touch-action: none;"><canvas id="signatureCanvas" style="width:100%; height:260px; display:block;"></canvas></div>
                <input type="hidden" name="recipient_signature_data" id="recipientSignatureData">
            </div>
            <div class="d-flex gap-2">
                <button type="button" id="clearSignature" class="btn btn-outline-secondary">Pulisci</button>
                <button type="submit" class="btn btn-primary flex-grow-1">Salva firma</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const canvas = document.getElementById('signatureCanvas');
    const context = canvas.getContext('2d');
    const form = document.getElementById('recipientSignatureForm');
    let drawing = false;
    let hasInk = false;
    function resize() { const rect = canvas.getBoundingClientRect(); const ratio = window.devicePixelRatio || 1; canvas.width = rect.width * ratio; canvas.height = rect.height * ratio; context.scale(ratio, ratio); context.lineWidth = 2.5; context.lineCap = 'round'; context.strokeStyle = '#111'; }
    function point(event) { const rect = canvas.getBoundingClientRect(); const touch = event.touches ? event.touches[0] : event; return {x: touch.clientX - rect.left, y: touch.clientY - rect.top}; }
    function start(event) { event.preventDefault(); drawing = true; const p = point(event); context.beginPath(); context.moveTo(p.x, p.y); }
    function move(event) { if (!drawing) return; event.preventDefault(); const p = point(event); context.lineTo(p.x, p.y); context.stroke(); hasInk = true; }
    function stop(event) { if (drawing) event.preventDefault(); drawing = false; }
    [['mousedown', start], ['mousemove', move], ['mouseup', stop], ['mouseleave', stop], ['touchstart', start], ['touchmove', move], ['touchend', stop]].forEach(([name, handler]) => canvas.addEventListener(name, handler, {passive: false}));
    document.getElementById('clearSignature').addEventListener('click', () => { context.clearRect(0, 0, canvas.width, canvas.height); hasInk = false; });
    form.addEventListener('submit', event => { if (!hasInk) { event.preventDefault(); alert('Firma vuota: fai firmare prima di salvare.'); return; } document.getElementById('recipientSignatureData').value = canvas.toDataURL('image/png'); });
    resize();
})();
</script>
@endpush
