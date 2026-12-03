<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
    @php($formVatRates = ($vatRates ?? collect([0, 4, 5, 10, 22]))->values())
    window.DDT_DATA = {
        initialItemIndex: {{ isset($ddt) ? $ddt->items->count() : 0 }},
        productCatalog: @json($productCatalog ?? []),
        vatRates: @json($formVatRates),
        defaultDate: "{{ old('ddt_date', isset($ddt) ? $ddt->ddt_date : now()->toDateString()) }}",
        ddtSeqs: @json($ddtSeqs ?? []),
        currentDdtNumber: "{{ old('ddt_number', isset($ddt) ? $ddt->ddt_number : '') }}",
        nextDdtNumber: "{{ $nextDdtNumber ?? '' }}",
        ddtNumbering: @json($ddtNumberingConfig ?? null),
        customerShippingAddressesUrl: "{{ route('ddts.customer_shipping_addresses') }}",
        initialCustomerName: "{{ old('customer_name', isset($ddt) ? optional($ddt->customer)->company_name : '') }}",
        selectedShippingAddressId: "{{ old('shipping_address_id', isset($ddt) ? ($ddt->shipping_address_id ?? '') : '') }}",
        productStoreUrl: "{{ route('products.store') }}",
        csrfToken: "{{ csrf_token() }}",
        productModalId: "ddtProductModal",
        productModalFormId: "ddtProductModalForm",
        productModalErrorId: "ddtProductModalError",
        productModalSaveBtnId: "ddtProductModalSaveBtn",
        thirdPartyEnabled: @json((bool) app(\App\Services\TenantFeatures::class)->enabled('third_party')),
        processingTypes: @json(($processingTypes ?? collect())->map(fn($t) => ['id' => $t->id, 'name' => $t->name])->values()),
        thirdPartyOpenInboundsUrl: "{{ \Illuminate\Support\Facades\Route::has('third-party.open-inbounds') ? route('third-party.open-inbounds') : '' }}",
        thirdPartyInboundAvailabilityUrlTemplate: "{{ \Illuminate\Support\Facades\Route::has('third-party.inbound-availability') ? route('third-party.inbound-availability', ['inboundDdt' => '__INBOUND_ID__']) : '' }}",
        thirdPartySuggestPriceUrl: "{{ \Illuminate\Support\Facades\Route::has('third-party.suggest-price') ? route('third-party.suggest-price') : '' }}",
        initialDdtType: "{{ old('ddt_type', isset($ddt) ? ($ddt->ddt_type ?? 'normal') : 'normal') }}",
        initialPrincipalCustomerId: "{{ old('principal_customer_id', isset($ddt) ? ($ddt->principal_customer_id ?? '') : '') }}",
        initialInboundDdtId: "{{ old('inbound_ddt_id', isset($ddt) ? ($ddt->inbound_ddt_id ?? '') : '') }}",
        initialDriverSignaturePath: "{{ isset($ddt) ? ($ddt->driver_signature_path ? route('ddts.signature-image', ['ddt' => $ddt, 'kind' => 'driver']) : '') : '' }}",
        initialRecipientSignaturePath: "{{ isset($ddt) ? ($ddt->recipient_signature_path ? route('ddts.signature-image', ['ddt' => $ddt, 'kind' => 'recipient']) : '') : '' }}",
    };
</script>

<script src="{{ asset('js/ddts-form.js') }}"></script>
    <script src="{{ asset('js/ddts-signatures.js') }}"></script>

@include('partials.unsaved_changes_warning')
