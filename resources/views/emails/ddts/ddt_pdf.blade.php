@php
    $customerName = $ddt->customer?->company_name ?? 'Cliente';
    $number = $ddt->ddt_number ? ('#' . $ddt->ddt_number) : ('#' . $ddt->id);
@endphp

<p>Gentile {{ $customerName }},</p>

<p>in allegato trova il DDT {{ $number }}.</p>

<p>Rimaniamo a disposizione per qualsiasi chiarimento.</p>

<p>Cordiali saluti,<br>
{{ config('app.name') }}</p>
