@php
    $customerName = $quote->customer?->company_name ?? 'Cliente';
    $number = $quote->quote_number ? ('#' . $quote->quote_number) : ('#' . $quote->id);
@endphp

<p>Gentile {{ $customerName }},</p>

<p>in allegato trova il preventivo {{ $number }}.</p>

<p>Rimaniamo a disposizione per qualsiasi chiarimento.</p>

<p>Cordiali saluti,<br>
{{ config('app.name') }}</p>
