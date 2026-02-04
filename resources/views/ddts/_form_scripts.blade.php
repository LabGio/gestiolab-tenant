<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
    window.DDT_DATA = {
        initialItemIndex: {{ isset($ddt) ? $ddt->items->count() : 0 }},
        productCatalog: @json($productCatalog ?? []),
        defaultDate: "{{ old('ddt_date', isset($ddt) ? $ddt->ddt_date : now()->toDateString()) }}",
        ddtSeqs: @json($ddtSeqs ?? []),
        currentDdtNumber: "{{ old('ddt_number', isset($ddt) ? $ddt->ddt_number : '') }}",
        nextDdtNumber: "{{ $nextDdtNumber ?? '' }}",
        customerShippingAddressesUrl: "{{ route('ddts.customer_shipping_addresses') }}",
        initialCustomerName: "{{ old('customer_name', isset($ddt) ? optional($ddt->customer)->company_name : '') }}",
        selectedShippingAddressId: "{{ old('shipping_address_id', isset($ddt) ? ($ddt->shipping_address_id ?? '') : '') }}",
        productStoreUrl: "{{ route('products.store') }}",
        csrfToken: "{{ csrf_token() }}",
        productModalId: "ddtProductModal",
        productModalFormId: "ddtProductModalForm",
        productModalErrorId: "ddtProductModalError",
        productModalSaveBtnId: "ddtProductModalSaveBtn",
    };
</script>

<script src="{{ asset('js/ddts-form.js') }}"></script>
