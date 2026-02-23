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

    public function rules(): array
    {
        $isAdvance = filter_var($this->input('is_advance', false), FILTER_VALIDATE_BOOLEAN);

        return [
            'customer_name' => 'required|string|max:255|exists:customers,company_name',
            'shipping_address_id' => 'nullable|integer|exists:addresses,address_id',
            'invoice_date' => 'required|date',
            'total' => 'nullable|numeric|min:0',
            'status' => 'required|string|max:255',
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
            'items.*.quantity' => $isAdvance ? 'nullable|integer|min:1' : 'required|integer|min:1',
            'items.*.price' => $isAdvance ? 'nullable|numeric|min:0' : 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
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
        });
    }
}
