<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<!-- Tom Select for searchable select (prevent creating new options) -->
<link href="https://cdn.jsdelivr.net/npm/tom-select/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/tom-select/dist/js/tom-select.complete.min.js"></script>

<script>
    @php($formVatRates = ($vatRates ?? collect([0, 4, 5, 10, 22]))->values())
    window.QUOTE_DATA = {
        initialItemIndex: {{ isset($quote) ? $quote->items->count() : 0 }},
        productPrices: @json($products->pluck('selling_price', 'id')),
        productNames: @json($products->pluck('selling_price', 'name')),
        productVatRates: @json($products->pluck('vat_rate', 'name')),
        productCatalog: @json($productCatalog ?? []),
        vatRates: @json($formVatRates),
        quoteSeqs: @json($quoteSeqs ?? []),
        productCreateUrl: "{{ route('products.create') }}",
        productStoreUrl: "{{ route('products.store') }}",
        csrfToken: "{{ csrf_token() }}",
        defaultDate: "{{ old('quote_date', isset($quote) ? $quote->quote_date : now()->toDateString()) }}",
        currentQuoteNumber: "{{ old('quote_number', $quote->quote_number ?? '') }}",
        quoteNumbering: @json($quoteNumberingConfig ?? null)
    };
</script>

<script src="{{ asset('js/quotes-form.js') }}"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const custEl = document.getElementById('customer_name');
        if (custEl && custEl.tagName === 'SELECT' && typeof TomSelect !== 'undefined') {
            new TomSelect(custEl, {
                create: false,
                allowEmptyOption: true,
                maxOptions: 1000,
                placeholder: '-- Seleziona un cliente --'
            });
        }
    });
</script>

@include('partials.unsaved_changes_warning')
