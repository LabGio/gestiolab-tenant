@php
    $customerName = $workOrder->context_customer_name;
    $reference = $workOrder->context_reference;
@endphp

<p>Buongiorno,</p>

<p>in allegato trova il PDF della registrazione ore relativa alla WorkOrder {{ $reference }}.</p>

@if(!empty($customerName))
    <p>Cliente: {{ $customerName }}</p>
@endif

<p>Cordiali saluti.</p>
