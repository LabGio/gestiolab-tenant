<!-- Flatpickr for nicer datepicker (Italian format) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/it.js"></script>

<script>
    @php
        $formVatRates = ($vatRates ?? collect([0, 4, 5, 10, 22]))->values();
        $formVatCodes = ($codiciIva ?? collect())->map(fn ($codiceIva) => [
            'id' => $codiceIva->id,
            'code' => $codiceIva->code,
            'description' => $codiceIva->description,
            'rate' => (float) $codiceIva->rate,
            'nature' => $codiceIva->nature,
            'special_rule' => $codiceIva->special_rule,
        ])->values();
        $formNatures = ($natures ?? collect())->map(fn ($nature) => [
            'id' => $nature->id,
            'nome' => $nature->nome,
            'rif_legge' => $nature->rif_legge,
        ])->values();
    @endphp
    window.INVOICE_DATA = {
        initialItemIndex: {{ isset($invoice) ? $invoice->items->count() : 0 }},
        productCatalog: @json($productCatalog ?? []),
        vatRates: @json($formVatRates),
        vatCodes: @json($formVatCodes),
        natures: @json($formNatures),
        defaultDate: "{{ old('invoice_date', isset($invoice) ? $invoice->invoice_date : now()->toDateString()) }}",
        customerShippingAddressesUrl: "{{ route('invoices.customer_shipping_addresses') }}",
        initialCustomerName: "{{ old('customer_name', isset($invoice) ? optional($invoice->customer)->company_name : '') }}",
        selectedShippingAddressId: "{{ old('shipping_address_id', isset($invoice) ? ($invoice->shipping_address_id ?? '') : '') }}",
        selectedPaymentMethodId: "{{ old('payment_method_id', isset($invoice) ? ($invoice->payment_method_id ?? '') : '') }}",
        invoiceSeqs: @json($invoiceSeqs ?? []),
        currentInvoiceNumber: "{{ old('invoice_number', isset($invoice) ? $invoice->invoice_number : '') }}",
        nextInvoiceNumber: "{{ $nextInvoiceNumber ?? '' }}",
        invoiceNumbering: @json($invoiceNumberingConfig ?? null),
        productStoreUrl: "{{ route('products.store') }}",
        csrfToken: "{{ csrf_token() }}",
        productModalId: "invoiceProductModal",
        productModalFormId: "invoiceProductModalForm",
        productModalErrorId: "invoiceProductModalError",
        productModalSaveBtnId: "invoiceProductModalSaveBtn",
        isAdvanceInitial: {{ old('is_advance', isset($invoice) ? (bool) $invoice->is_advance : false) ? 'true' : 'false' }},
        isFinalInitial: {{ old('is_final_invoice', isset($invoice) ? $invoice->advanceInvoices->isNotEmpty() : false) ? 'true' : 'false' }},
        advanceAmountInitial: "{{ old('advance_amount', isset($invoice) ? ($invoice->advance_amount ?? '') : '') }}",
    };
</script>

<script src="{{ asset('js/invoices-form.js') }}"></script>

@include('partials.unsaved_changes_warning')
