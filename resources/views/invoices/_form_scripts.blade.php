<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
    window.INVOICE_DATA = {
        initialItemIndex: {{ isset($invoice) ? $invoice->items->count() : 0 }},
        productPrices: @json($products->pluck('selling_price', 'name')),
        productVatRates: @json($products->pluck('vat_rate', 'name')),
        productCatalog: @json($productCatalog ?? []),
        defaultDate: "{{ old('invoice_date', isset($invoice) ? $invoice->invoice_date : now()->toDateString()) }}",
        invoiceSeqs: @json($invoiceSeqs ?? []),
        currentInvoiceNumber: "{{ old('invoice_number', isset($invoice) ? $invoice->invoice_number : '') }}",
        nextInvoiceNumber: "{{ $nextInvoiceNumber ?? '' }}",
    };
</script>

<script src="{{ asset('js/invoices-form.js') }}"></script>
