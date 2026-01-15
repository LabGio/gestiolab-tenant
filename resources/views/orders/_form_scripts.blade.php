<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
    window.ORDER_DATA = {
        initialItemIndex: {{ isset($order) ? $order->items->count() : 0 }},
        productPrices: @json($products->pluck('selling_price', 'id')),
        productNames: @json($products->pluck('selling_price', 'name')),
        productVatRates: @json($products->pluck('vat_rate', 'name')),
        orderSeqs: @json($orderSeqs ?? []),
        defaultDate: "{{ old('order_date', isset($order) ? $order->order_date : now()->toDateString()) }}",
        currentOrderNumber: "{{ old('order_number', $order->order_number ?? '') }}"
    };
</script>

<script src="{{ asset('js/orders-form.js') }}"></script>
