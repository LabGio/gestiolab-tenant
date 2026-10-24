<?php

namespace App\Services;

use App\Models\Ddt;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryStockService
{
    public function applyManualMovement(
        Product $product,
        string $operation,
        float $quantity,
        ?string $notes,
        ?int $userId
    ): ?StockMovement {
        return DB::transaction(function () use ($product, $operation, $quantity, $notes, $userId) {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $current = $this->toMilliunits((float) $lockedProduct->stock);
            $requested = $this->toMilliunits($quantity);

            $delta = match ($operation) {
                'in' => $requested,
                'out' => -$requested,
                'count' => $requested - $current,
                default => throw ValidationException::withMessages([
                    'operation' => 'Operazione di magazzino non valida.',
                ]),
            };

            if ($delta === 0) {
                return null;
            }

            if ($delta < 0 && abs($delta) > $current) {
                throw ValidationException::withMessages([
                    'quantity' => 'La quantità da scaricare supera la giacenza disponibile.',
                ]);
            }

            $newStock = $current + $delta;
            $lockedProduct->stock = $this->fromMilliunits($newStock);
            $lockedProduct->tracks_stock = true;
            $lockedProduct->save();

            return StockMovement::query()->create([
                'product_id' => $lockedProduct->id,
                'direction' => $delta > 0 ? 'in' : 'out',
                'quantity' => $this->fromMilliunits(abs($delta)),
                'reason' => match ($operation) {
                    'in' => 'manual_receipt',
                    'out' => 'manual_issue',
                    'count' => 'inventory_count',
                },
                'notes' => $notes,
                'created_by' => $userId,
            ]);
        });
    }

    public function recordOpeningStock(Product $product, float $quantity, ?int $userId): void
    {
        $units = $this->toMilliunits($quantity);
        if ($units <= 0) {
            return;
        }

        DB::transaction(function () use ($product, $units, $userId) {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $lockedProduct->stock = $this->fromMilliunits($units);
            $lockedProduct->tracks_stock = true;
            $lockedProduct->save();

            StockMovement::query()->create([
                'product_id' => $lockedProduct->id,
                'direction' => 'in',
                'quantity' => $this->fromMilliunits($units),
                'reason' => 'opening_balance',
                'notes' => 'Giacenza iniziale',
                'created_by' => $userId,
            ]);
        });
    }

    public function syncDeliveredDdt(Ddt $ddt, ?int $userId = null, ?bool $delivered = null): void
    {
        DB::transaction(function () use ($ddt, $userId, $delivered) {
            $ddt = Ddt::query()->lockForUpdate()->findOrFail($ddt->id);
            $movements = StockMovement::query()
                ->where('ddt_id', $ddt->id)
                ->get();

            $currentByProduct = [];
            foreach ($movements as $movement) {
                $units = $this->toMilliunits((float) $movement->quantity);
                $currentByProduct[$movement->product_id] = ($currentByProduct[$movement->product_id] ?? 0)
                    + ($movement->direction === 'out' ? $units : -$units);
            }

            $desiredByProduct = [];
            $shouldBeDelivered = $delivered ?? ($ddt->status === 'delivered');
            if ($shouldBeDelivered && ! $ddt->isThirdPartyOutbound()) {
                foreach ($ddt->items()->get(['product_id', 'quantity']) as $item) {
                    $desiredByProduct[$item->product_id] = ($desiredByProduct[$item->product_id] ?? 0)
                        + $this->toMilliunits((float) $item->quantity);
                }
            }

            $productIds = collect(array_keys($currentByProduct + $desiredByProduct))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort()
                ->values();

            $products = Product::withTrashed()
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $trackedProductIds = Product::withTrashed()
                ->whereIn('id', $productIds)
                ->where('tracks_stock', true)
                ->pluck('id')
                ->all();
            $trackedProductIds = array_fill_keys($trackedProductIds, true);

            foreach ($productIds as $productId) {
                $product = $products->get($productId);
                $hasExistingMovements = array_key_exists($productId, $currentByProduct);
                if (! $product || (! isset($trackedProductIds[$productId]) && ! $hasExistingMovements)) {
                    continue;
                }

                $desired = isset($trackedProductIds[$productId]) ? ($desiredByProduct[$productId] ?? 0) : 0;
                $delta = $desired - ($currentByProduct[$productId] ?? 0);
                if ($delta === 0) {
                    continue;
                }

                $stock = $this->toMilliunits((float) $product->stock);
                if ($delta > 0 && $delta > $stock) {
                    $available = number_format($stock / 1000, 3, ',', '.');
                    $requested = number_format($delta / 1000, 3, ',', '.');
                    throw ValidationException::withMessages([
                        'items' => "Giacenza insufficiente per {$product->name}: disponibili {$available}, richiesti {$requested}.",
                    ]);
                }

                $newStock = $stock - $delta;
                $product->stock = $this->fromMilliunits($newStock);
                $product->save();

                StockMovement::query()->create([
                    'product_id' => $product->id,
                    'ddt_id' => $ddt->id,
                    'direction' => $delta > 0 ? 'out' : 'in',
                    'quantity' => $this->fromMilliunits(abs($delta)),
                    'reason' => $delta > 0 ? 'ddt_delivery' : 'ddt_reversal',
                    'notes' => 'DDT '.($ddt->ddt_number ?: '#'.$ddt->id),
                    'created_by' => $userId,
                ]);
            }
        });
    }

    private function toMilliunits(float $quantity): int
    {
        return (int) round($quantity * 1000);
    }

    private function fromMilliunits(int $quantity): string
    {
        return number_format($quantity / 1000, 3, '.', '');
    }
}
