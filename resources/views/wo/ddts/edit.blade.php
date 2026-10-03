@extends('wo.layouts.app')

@section('content')
<div class="wo-page-intro mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between gap-3 align-items-md-start">
        <div>
            <div class="wo-kicker mb-2">Materiali intervento</div>
            <h1 class="h3 mb-1">DDT {{ $ddt->ddt_number ?: ('#' . $ddt->id) }}</h1>
            <div class="fw-semibold">{{ $customer->company_name }}</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('wo.work-orders.ddts.pdf', [$workOrder, $ddt]) }}" class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener">PDF</a>
            <a href="{{ route('wo.work-orders.ddts.index', $workOrder) }}" class="btn btn-outline-secondary btn-sm">Elenco</a>
        </div>
    </div>
</div>

<div class="wo-card mb-3">
    <div class="card-body d-flex flex-column flex-sm-row justify-content-between gap-3 align-items-sm-center">
        <div>
            <div class="wo-kicker mb-1">Firma destinatario</div>
            <div>{{ $ddt->recipient_signature ? $ddt->recipient_signature : 'Da raccogliere' }}</div>
        </div>
        <a href="{{ route('wo.work-orders.ddts.signature', [$workOrder, $ddt]) }}" class="btn btn-dark">{{ $ddt->recipient_signature ? 'Aggiorna firma' : 'Firma destinatario' }}</a>
    </div>
</div>

@include('wo.ddts.form')

<form method="POST" action="{{ route('wo.work-orders.ddts.destroy', [$workOrder, $ddt]) }}" onsubmit="return confirm('Eliminare questo DDT? L’operazione non può essere annullata.')" class="mb-4">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn btn-outline-danger w-100">Elimina DDT</button>
</form>
@endsection
