<?php

namespace App\Http\Requests;

use App\Models\Invoice;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class InvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = (array) $this->input('items', []);
        if ($items === []) {
            return;
        }

        $productIds = collect($items)
            ->pluck('product_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $products = Product::query()
            ->whereIn('id', $productIds->all())
            ->get(['id', 'vat_rate', 'nature_id'])
            ->keyBy('id');

        foreach ($items as $index => $item) {
            $product = $products->get((int) ($item['product_id'] ?? 0));
            $vatRate = $item['vat_rate'] ?? ($product?->vat_rate ?? null);
            $vatValue = is_numeric($vatRate) ? (float) $vatRate : 0.0;

            if ((float) $vatValue === 0.0) {
                $items[$index]['nature_id'] = $item['nature_id'] ?? ($product?->nature_id ?? null);
            } else {
                $items[$index]['nature_id'] = null;
            }
        }

        $this->merge(['items' => $items]);
    }

    public function rules(): array
    {
        $isAdvance = filter_var($this->input('is_advance', false), FILTER_VALIDATE_BOOLEAN);

        return [
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'shipping_address_id' => 'nullable|integer|exists:addresses,address_id',
            'payment_method_id' => 'nullable|integer|exists:payment_methods,id',
            'invoice_date' => 'required|date',
            'total' => 'nullable|numeric|min:0',
            'status' => 'required|in:draft,issued,sent,partially_paid,paid',
            'is_advance' => 'nullable|boolean',
            'advance_amount' => 'nullable|numeric|min:0.01',
            'is_final_invoice' => 'nullable|boolean',
            'advance_invoice_ids' => 'nullable|array',
            'advance_invoice_ids.*' => 'integer|exists:invoices,id',

            'items' => $isAdvance ? 'nullable|array' : 'array',
            'items.*.product_id' => $isAdvance ? 'nullable|integer|exists:products,id' : 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => $isAdvance
                ? 'nullable|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/'
                : 'required|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/',
            'items.*.price' => $isAdvance ? 'nullable|numeric|min:0' : 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.nature_id' => 'nullable|integer|exists:nature,id',
            'items.*.codice_iva_id' => 'nullable|integer|exists:codici_iva,id',
            'items.*.subtotal' => $isAdvance ? 'nullable|numeric|min:0' : 'required|numeric|min:0',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $isAdvance = filter_var($this->input('is_advance', false), FILTER_VALIDATE_BOOLEAN);
            $isFinalInvoice = filter_var($this->input('is_final_invoice', false), FILTER_VALIDATE_BOOLEAN);
            $advanceIds = array_values(array_filter((array) $this->input('advance_invoice_ids', [])));

            if ($isAdvance && !$this->filled('advance_amount')) {
                $validator->errors()->add('advance_amount', 'L\'importo acconto è obbligatorio per una fattura d\'acconto.');
            }

            if (!$isAdvance && $isFinalInvoice && empty($advanceIds)) {
                $validator->errors()->add('advance_invoice_ids', 'Per una fattura a saldo devi selezionare almeno una fattura d\'acconto.');
            }

            if (!$isAdvance && !empty($advanceIds)) {
                $advances = Invoice::query()
                    ->whereIn('id', $advanceIds)
                    ->get(['id', 'customer_id', 'is_advance', 'final_invoice_id']);

                if ($advances->count() !== count($advanceIds)) {
                    $validator->errors()->add('advance_invoice_ids', 'Una o più fatture d\'acconto selezionate non sono valide.');
                    return;
                }

                foreach ($advances as $advance) {
                    if (!(bool) $advance->is_advance) {
                        $validator->errors()->add('advance_invoice_ids', 'Sono selezionabili solo fatture marcate come acconto.');
                        break;
                    }

                    if (!is_null($advance->final_invoice_id)) {
                        $validator->errors()->add('advance_invoice_ids', 'Una delle fatture d\'acconto selezionate è già collegata a una fattura finale.');
                        break;
                    }
                }
            }

            if ($isAdvance) {
                $items = (array) $this->input('items', []);
                $productIds = collect($items)
                    ->pluck('product_id')
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->values();

                if ($productIds->isNotEmpty()) {
                    $physicalCount = Product::query()
                        ->whereIn('id', $productIds->all())
                        ->where('stock', '>', 0)
                        ->count();

                    if ($physicalCount > 0) {
                        $validator->errors()->add('items', 'Per le fatture d\'acconto non sono ammessi prodotti fisici: usa solo servizi/voci descrittive.');
                    }
                }
            }

            if (!$isAdvance) {
                foreach ((array) $this->input('items', []) as $index => $item) {
                    $vatRate = is_numeric($item['vat_rate'] ?? null) ? (float) $item['vat_rate'] : 0.0;
                    $natureId = $item['nature_id'] ?? null;

                    if ((float) $vatRate === 0.0 && empty($natureId)) {
                        $validator->errors()->add("items.$index.nature_id", 'La natura IVA è obbligatoria quando l\'aliquota IVA della riga è 0%.');
                    }
                }
            }
        });
    }
}
