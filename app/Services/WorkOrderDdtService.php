<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Customer;
use App\Models\Ddt;
use App\Models\Product;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkOrderDdtService
{
    public function __construct(
        private readonly ProductSerialDdtLinker $serialLinker,
        private readonly InventoryStockService $inventoryStockService
    ) {}

    public function catalog(): Collection
    {
        return Product::query()
            ->where('is_active', true)
            ->with('serials:id,product_id,serial_number,status,invoice_id,invoice_item_id')
            ->orderBy('name')
            ->get(['id', 'sku', 'barcode', 'name', 'description', 'selling_price', 'vat_rate', 'nature_id'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'name' => $product->name,
                'description' => $product->description,
                'selling_price' => $product->selling_price,
                'vat_rate' => $product->vat_rate,
                'serials' => $product->serials->map(fn ($serial) => [
                    'id' => $serial->id,
                    'serial_number' => $serial->serial_number,
                    'status' => $serial->status,
                    'invoice_id' => $serial->invoice_id,
                    'invoice_item_id' => $serial->invoice_item_id,
                ])->values(),
            ]);
    }

    public function create(WorkOrder $workOrder, array $data): Ddt
    {
        $customer = $this->customerFor($workOrder);
        $shippingAddressId = $this->validateShippingAddress($customer, $data['shipping_address_id'] ?? null);

        return DB::transaction(function () use ($workOrder, $data, $customer, $shippingAddressId) {
            $ddt = Ddt::create([
                'work_order_id' => $workOrder->id,
                'customer_id' => $customer->id,
                'shipping_address_id' => $shippingAddressId,
                'ddt_date' => $data['ddt_date'],
                'total' => 0,
                'status' => $data['status'],
                'packages_count' => $data['packages_count'] ?? null,
                'goods_appearance' => $data['goods_appearance'] ?? null,
                'transportation_method' => $data['transportation_method'] ?? null,
                'freight_type' => $data['freight_type'] ?? null,
                'reason' => $data['reason'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->replaceItems($ddt, $data['items']);
            $this->inventoryStockService->syncDeliveredDdt($ddt, auth()->id());

            return $ddt;
        });
    }

    public function update(Ddt $ddt, WorkOrder $workOrder, array $data): void
    {
        $ddt->assertWritable();
        $customer = $this->customerFor($workOrder);
        $shippingAddressId = $this->validateShippingAddress($customer, $data['shipping_address_id'] ?? null);

        DB::transaction(function () use ($ddt, $data, $customer, $shippingAddressId) {
            $ddt->update([
                'customer_id' => $customer->id,
                'shipping_address_id' => $shippingAddressId,
                'ddt_date' => $data['ddt_date'],
                'status' => $data['status'],
                'packages_count' => $data['packages_count'] ?? null,
                'goods_appearance' => $data['goods_appearance'] ?? null,
                'transportation_method' => $data['transportation_method'] ?? null,
                'freight_type' => $data['freight_type'] ?? null,
                'reason' => $data['reason'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->replaceItems($ddt, $data['items']);
            $this->inventoryStockService->syncDeliveredDdt($ddt, auth()->id());
        });
    }

    public function delete(Ddt $ddt): void
    {
        $ddt->assertWritable();
        foreach (['recipient', 'driver'] as $kind) {
            $path = $ddt->{$kind.'_signature_path'};
            if ($path) {
                TenantSignatureStorage::ddt($ddt, $kind, $path);
            }
        }
        DB::transaction(function () use ($ddt) {
            $serialIds = $ddt->items()
                ->with('serials:id')
                ->get()
                ->flatMap(fn ($item) => $item->serials->pluck('id'))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            $connection = $ddt->getConnectionName();
            $this->inventoryStockService->syncDeliveredDdt($ddt, auth()->id(), false);
            $ddt->delete();
            $this->serialLinker->refreshSerialStatuses($serialIds, $connection);
        });
        $this->deleteSignature($ddt->recipient_signature_path);
        $this->deleteSignature($ddt->driver_signature_path);
    }

    public function saveRecipientSignature(Ddt $ddt, string $signedBy, string $dataUrl): void
    {
        $ddt = Ddt::query()->findOrFail($ddt->getKey());
        $ddt->assertWritable();
        $oldPath = $ddt->recipient_signature_path;
        if ($oldPath) {
            TenantSignatureStorage::ddt($ddt, 'recipient', $oldPath);
        }
        $path = $this->storeSignatureDataUrl($dataUrl, $ddt->id, $ddt->tenant_id);
        $saved = false;
        try {
            $saved = $ddt->forceFill([
                'recipient_signature' => trim($signedBy),
                'recipient_signature_path' => $path,
            ])->save();
            if (!$saved) {
                throw new \RuntimeException('Impossibile salvare la firma del DDT.');
            }
        } finally {
            if (!$saved) {
                $this->deleteSignature($path);
            }
        }
        $this->deleteSignature($oldPath);
    }

    private function replaceItems(Ddt $ddt, array $items): void
    {
        $productIds = collect($items)->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->values();
        $products = Product::query()
            ->where('is_active', true)
            ->whereIn('id', $productIds)
            ->withCount('serials')
            ->get()
            ->keyBy('id');

        if ($products->count() !== $productIds->count()) {
            throw ValidationException::withMessages([
                'items' => 'Uno o più prodotti selezionati non sono disponibili.',
            ]);
        }

        $this->validateSerialSelections($items, $products);

        $oldSerialIds = $ddt->items()
            ->with('serials:id')
            ->get()
            ->flatMap(fn ($item) => $item->serials->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $ddt->items()->delete();
        $ddt->unsetRelation('items');

        $total = 0;
        $serialIdsByDdtItemId = [];

        foreach ($items as $item) {
            /** @var Product $product */
            $product = $products->get((int) $item['product_id']);
            $quantity = round((float) $item['quantity'], 3);
            $price = round((float) ($product->selling_price ?? 0), 2);
            $subtotal = round($quantity * $price, 2);
            $total += $subtotal;

            $ddtItem = $ddt->items()->create([
                'product_id' => $product->id,
                'nameproduct' => Str::limit((string) $product->name, 100, ''),
                'description' => $product->description,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'quantity' => $quantity,
                'price' => $price,
                'vat_rate' => $product->vat_rate ?? 0,
                'nature_id' => (float) ($product->vat_rate ?? 0) === 0.0 ? $product->nature_id : null,
                'subtotal' => $subtotal,
            ]);

            $serialIdsByDdtItemId[$ddtItem->id] = collect($item['serial_ids'] ?? [])
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        $ddt->forceFill(['total' => round($total, 2)])->save();
        $ddt->unsetRelation('items');
        $this->serialLinker->syncForDdt($ddt, $serialIdsByDdtItemId, $oldSerialIds);
    }

    private function customerFor(WorkOrder $workOrder): Customer
    {
        $workOrder->loadMissing('workOrderable');
        $customer = $workOrder->workOrderable?->customer;

        if (! $customer instanceof Customer) {
            throw ValidationException::withMessages([
                'work_order' => 'La WorkOrder non ha un cliente valido per creare un DDT.',
            ]);
        }

        return $customer;
    }

    private function validateShippingAddress(Customer $customer, mixed $addressId): ?int
    {
        if (empty($addressId)) {
            return null;
        }

        $valid = Address::query()
            ->where('address_id', (int) $addressId)
            ->where('customer_id', $customer->id)
            ->ofType('SHIPPING')
            ->exists();

        if (! $valid) {
            throw ValidationException::withMessages([
                'shipping_address_id' => 'Indirizzo di spedizione non valido per il cliente della WorkOrder.',
            ]);
        }

        return (int) $addressId;
    }

    private function validateSerialSelections(array $items, Collection $products): void
    {
        $messages = [];

        foreach ($items as $index => $item) {
            $product = $products->get((int) $item['product_id']);
            if (! $product || (int) $product->serials_count === 0) {
                continue;
            }

            $quantity = round((float) $item['quantity'], 3);
            $serialCount = collect($item['serial_ids'] ?? [])->filter()->unique()->count();

            if (abs($quantity - round($quantity)) > 0.0001) {
                $messages["items.$index.quantity"] = 'I prodotti con serial number devono avere quantità intera.';
            }

            if ((int) round($quantity) !== $serialCount) {
                $messages["items.$index.serial_ids"] = 'Seleziona un serial number per ogni pezzo spedito.';
            }
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    private function storeSignatureDataUrl(string $dataUrl, int $ddtId, int $tenantId): string
    {
        if (! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            throw ValidationException::withMessages([
                'recipient_signature_data' => 'Firma non valida (atteso PNG).',
            ]);
        }

        $binary = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);
        if ($binary === false) {
            throw ValidationException::withMessages([
                'recipient_signature_data' => 'Firma non valida (base64).',
            ]);
        }

        $path = 'tenant-'.$tenantId.'/ddt/ddt_'.$ddtId.'_recipient_'.now()->format('Ymd_His').'_'.Str::random(8).'.png';
        TenantPrivateStorage::assertNoSymlinks('signatures', $path);
        if (!Storage::disk('signatures')->put($path, $binary)) {
            throw new \RuntimeException('Impossibile scrivere il file della firma del DDT.');
        }

        return $path;
    }

    private function deleteSignature(?string $path): void
    {
        if (! empty($path)) {
            TenantPrivateStorage::assertNoSymlinks('signatures', $path);
            if (!Storage::disk('signatures')->delete(ltrim($path, '/'))) {
                throw new \RuntimeException('Impossibile eliminare il file della firma del DDT.');
            }
        }
    }
}
