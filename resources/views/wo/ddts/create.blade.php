@extends('wo.layouts.app')

@section('content')
<div class="wo-page-intro mb-4">
    <div class="d-flex justify-content-between gap-3 align-items-start">
        <div>
            <div class="wo-kicker mb-2">Materiali intervento</div>
            <h1 class="h3 mb-1">Nuovo DDT</h1>
            <div class="fw-semibold">{{ $customer->company_name }}</div>
        </div>
        <a href="{{ route('wo.work-orders.ddts.index', $workOrder) }}" class="btn btn-outline-secondary btn-sm">Indietro</a>
    </div>
</div>
@include('wo.ddts.form')
@endsection
