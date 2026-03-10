@php
    $number = $invoice->invoice_number ?: ('#' . $invoice->id);
    $customerName = optional($invoice->customer)->company_name;
@endphp

<p>Buongiorno,</p>

<p>in allegato trova la fattura {{ $number }}.</p>

@if(!empty($customerName))
    <p>Cliente: {{ $customerName }}</p>
@endif

<p>Cordiali saluti.</p>
