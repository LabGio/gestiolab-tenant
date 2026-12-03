<?php

namespace App\Services;

use App\Models\Ddt;
use App\Models\ProductSerial;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductSerialDdtLinker
{
    /**
     * @param array<int,array<int,int|string>> $serialIdsByDdtItemId
     * @param array<int,int|string> $extraTouchedSerialIds
     */
    public function syncForDdt(Ddt $ddt, array $serialIdsByDdtItemId, array $extraTouchedSerialIds = []): void
    {
        $connection = $ddt->getConnectionName();

        DB::connection($connection)->transaction(function () use ($ddt, $serialIdsByDdtItemId, $extraTouchedSerialIds, $connection) {
            $ddt->loadMissing('items');

            $normalizedMap = [];
            foreach ($serialIdsByDdtItemId as $ddtItemId => $serialIds) {
                $normalizedMap[(int) $ddtItemId] = collect($serialIds)
                    ->filter(fn ($id) => $id !== null && $id !== '')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            }

            $selectedSerialIds = collect($normalizedMap)
                ->flatten()
                ->filter()
                ->unique()
                ->values();

            $selectedSerials = ProductSerial::on($connection)
                ->whereIn('id', $selectedSerialIds->all())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($selectedSerials->count() !== $selectedSerialIds->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Uno o più serial number selezionati non sono validi.',
                ]);
            }

            if ($selectedSerialIds->isNotEmpty()) {
                $conflicts = DB::connection($connection)
                    ->table('ddt_item_serials')
                    ->join('ddt_items', 'ddt_items.id', '=', 'ddt_item_serials.ddt_item_id')
                    ->where('ddt_item_serials.tenant_id', app(TenantContext::class)->current()->getKey())
                    ->whereIn('ddt_item_serials.product_serial_id', $selectedSerialIds->all())
                    ->where('ddt_items.ddt_id', '!=', $ddt->id)
                    ->pluck('ddt_item_serials.product_serial_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values();

                if ($conflicts->isNotEmpty()) {
                    $serialNumbers = $selectedSerials->only($conflicts->all())->pluck('serial_number')->filter()->values()->all();
                    throw ValidationException::withMessages([
                        'items' => 'Alcuni serial number risultano già collegati a un altro DDT: ' . implode(', ', $serialNumbers),
                    ]);
                }
            }

            $currentSerialIds = DB::connection($connection)
                ->table('ddt_item_serials')
                ->join('ddt_items', 'ddt_items.id', '=', 'ddt_item_serials.ddt_item_id')
                ->where('ddt_item_serials.tenant_id', app(TenantContext::class)->current()->getKey())
                ->where('ddt_items.ddt_id', $ddt->id)
                ->pluck('ddt_item_serials.product_serial_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            foreach ($ddt->items as $item) {
                $requestedIds = $normalizedMap[(int) $item->id] ?? [];

                foreach ($requestedIds as $serialId) {
                    /** @var ProductSerial|null $serial */
                    $serial = $selectedSerials->get($serialId);
                    if (!$serial) {
                        continue;
                    }

                    if ((int) $serial->product_id !== (int) $item->product_id) {
                        throw ValidationException::withMessages([
                            'items' => "Il serial {$serial->serial_number} non appartiene al prodotto selezionato.",
                        ]);
                    }

                    if (!empty($serial->invoice_id) && (int) $serial->invoice_id !== (int) $ddt->invoice_id) {
                        throw ValidationException::withMessages([
                            'items' => "Il serial {$serial->serial_number} risulta già associato a un'altra fattura.",
                        ]);
                    }

                    if (in_array($serial->status, ['returned', 'defective'], true)) {
                        throw ValidationException::withMessages([
                            'items' => "Il serial {$serial->serial_number} non è spedibile perché in stato {$serial->status}.",
                        ]);
                    }
                }

                $item->serials()->sync($requestedIds);
            }

            $touchedIds = collect($extraTouchedSerialIds)
                ->merge($currentSerialIds)
                ->merge($selectedSerialIds)
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            $this->refreshSerialStatuses($touchedIds, $connection);
        });
    }

    /**
     * @param array<int,int|string> $serialIds
     */
    public function refreshSerialStatuses(array $serialIds, ?string $connection = null): void
    {
        $normalizedIds = collect($serialIds)
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($normalizedIds->isEmpty()) {
            return;
        }

        ProductSerial::on($connection)
            ->whereIn('id', $normalizedIds->all())
            ->with(['invoice:id,status'])
            ->withCount('ddtItems')
            ->get()
            ->each(function (ProductSerial $serial) {
                $hasDdtLinks = (int) ($serial->ddt_items_count ?? 0) > 0;
                $currentStatus = (string) $serial->status;
                $newStatus = $currentStatus;
                $soldAt = $serial->sold_at;

                if ($serial->invoice_id) {
                    $invoiceStatus = (string) optional($serial->invoice)->status;
                    if (in_array($invoiceStatus, ['issued', 'sent', 'partially_paid', 'paid'], true)) {
                        $newStatus = 'sold';
                        $soldAt = $soldAt ?? now();
                    } else {
                        $newStatus = $hasDdtLinks ? 'shipped' : 'reserved';
                        $soldAt = null;
                    }
                } elseif ($hasDdtLinks) {
                    $newStatus = 'shipped';
                    $soldAt = null;
                } elseif (!in_array($currentStatus, ['returned', 'defective'], true)) {
                    $newStatus = 'available';
                    $soldAt = null;
                }

                if ($serial->status !== $newStatus || $serial->sold_at != $soldAt) {
                    $serial->status = $newStatus;
                    $serial->sold_at = $soldAt;
                    $serial->save();
                }
            });
    }
}
