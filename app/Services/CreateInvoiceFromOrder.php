<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class CreateInvoiceFromOrder
{
    public function __construct(
        private readonly CreateDdtFromOrder $createDdtFromOrder,
        private readonly CreateInvoiceFromDdts $createInvoiceFromDdts,
    ) {
    }

    /**
     * @param array<string,mixed> $options
     */
    public function execute(Order $order, array $options = []): Invoice
    {
        $order->loadMissing('invoice', 'items.product');

        if ($order->invoice) {
            throw ValidationException::withMessages([
                'order' => 'Esiste già una fattura per questo ordine.'
            ]);
        }

        $createDdt = (bool) Arr::get($options, 'create_ddt', true);
        if (!$createDdt) {
            throw ValidationException::withMessages([
                'order' => 'Per generare la fattura da ordine è necessario creare un DDT (automatico) o selezionare DDT esistenti.'
            ]);
        }

        $quantities = Arr::get($options, 'quantities', []);
        $ddtAttributes = Arr::get($options, 'ddt_attributes', []);

        $ddt = $this->createDdtFromOrder->execute($order, is_array($quantities) ? $quantities : [], $ddtAttributes);

        return $this->createInvoiceFromDdts->execute([$ddt]);
    }
}
