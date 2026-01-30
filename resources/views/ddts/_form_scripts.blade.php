<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
    window.DDT_DATA = {
        initialItemIndex: {{ isset($ddt) ? $ddt->items->count() : 0 }},
        productPrices: @json($products->pluck('selling_price', 'name')),
        productVatRates: @json($products->pluck('vat_rate', 'name')),
        productCatalog: @json($productCatalog ?? []),
        defaultDate: "{{ old('ddt_date', isset($ddt) ? $ddt->ddt_date : now()->toDateString()) }}",
        ddtSeqs: @json($ddtSeqs ?? []),
        currentDdtNumber: "{{ old('ddt_number', isset($ddt) ? $ddt->ddt_number : '') }}",
        nextDdtNumber: "{{ $nextDdtNumber ?? '' }}",
    };
</script>

<script src="{{ asset('js/ddts-form.js') }}"></script>
