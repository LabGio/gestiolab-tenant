<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
    window.QUOTE_DATA = {
        initialItemIndex: {{ isset($quote) ? $quote->items->count() : 0 }},
        productPrices: @json($products->pluck('selling_price', 'id')),
        productNames: @json($products->pluck('selling_price', 'name')),
        productVatRates: @json($products->pluck('vat_rate', 'name')),
        quoteSeqs: @json($quoteSeqs ?? []),
        defaultDate: "{{ old('quote_date', isset($quote) ? $quote->quote_date : now()->toDateString()) }}",
        currentQuoteNumber: "{{ old('quote_number', $quote->quote_number ?? '') }}"
    };
</script>

<script src="/js/quotes-form.js"></script>
