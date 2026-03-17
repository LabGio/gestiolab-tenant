<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\ProductSerial;
use Illuminate\Support\Facades\DB;

class ProductSerialInvoiceLinker
{
    /**
     * Allinea i serial number all'attuale contenuto della fattura.
     *
     * - status invoice=draft => serials "reserved"
     * - status invoice=sent/paid => serials "sold" (sold_at valorizzato)
     *
     * Ritorna un array di warning (es. serial mancanti).
     *
     * @return array<int,string>
     */
    public function syncForInvoice(Invoice $invoice): array
    {
        $targetStatus = $invoice->status === 'draft' ? 'reserved' : 'sold';
        $ddtLinkedStatus = $invoice->status === 'draft' ? 'shipped' : 'sold';

        $connection = $invoice->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($invoice, $targetStatus, $ddtLinkedStatus, $connection) {
            $invoice->loadMissing('items.ddtItems.serials');

            $requiredSerialIdsByItemId = [];
            $requiredSerialIds = [];

            foreach ($invoice->items as $item) {
                $ids = $item->ddtItems
                    ->flatMap(fn ($ddtItem) => $ddtItem->serials)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $requiredSerialIdsByItemId[(int) $item->id] = $ids;
                $requiredSerialIds = array_merge($requiredSerialIds, $ids);
            }

            $requiredSerialIds = array_values(array_unique(array_map('intval', $requiredSerialIds)));

            // Se le righe sono state ricreate, potrebbero essere cambiate le PK: stacchiamo solo invoice_item_id.
            ProductSerial::on($connection)
                ->where('invoice_id', $invoice->id)
                ->update(['invoice_item_id' => null]);

            foreach ($invoice->items as $item) {
                $forcedSerialIds = $requiredSerialIdsByItemId[(int) $item->id] ?? [];
                if (empty($forcedSerialIds)) {
                    continue;
                }

                $forcedSerials = ProductSerial::on($connection)
                    ->whereIn('id', $forcedSerialIds)
                    ->lockForUpdate()
                    ->get();

                foreach ($forcedSerials as $serial) {
                    $serial->invoice_id = $invoice->id;
                    $serial->invoice_item_id = $item->id;
                    $serial->status = $ddtLinkedStatus;
                    $serial->sold_at = $ddtLinkedStatus === 'sold' ? ($serial->sold_at ?? now()) : null;
                    $serial->save();
                }
            }

            $warnings = [];

            /** @var array<int,int> $neededByProduct */
            $neededByProduct = [];
            foreach ($invoice->items as $item) {
                $neededByProduct[(int) $item->product_id] = ($neededByProduct[(int) $item->product_id] ?? 0) + (int) $item->quantity;
            }

            // Rilascia eventuali "reserved" in eccesso se sono ancora riservati per questa fattura.
            foreach ($neededByProduct as $productId => $neededQty) {
                $already = ProductSerial::on($connection)
                    ->where('invoice_id', $invoice->id)
                    ->where('product_id', $productId)
                    ->count();

                $extra = $already - $neededQty;
                if ($extra > 0) {
                    $toRelease = ProductSerial::on($connection)
                        ->where('invoice_id', $invoice->id)
                        ->where('product_id', $productId)
                        ->when(!empty($requiredSerialIds), function ($query) use ($requiredSerialIds) {
                            $query->whereNotIn('id', $requiredSerialIds);
                        })
                        ->whereIn('status', ['reserved', 'shipped'])
                        ->orderBy('id', 'desc')
                        ->limit($extra)
                        ->get();

                    foreach ($toRelease as $serial) {
                        $serial->update([
                            'invoice_id' => null,
                            'invoice_item_id' => null,
                            'status' => 'available',
                            'sold_at' => null,
                        ]);
                    }
                }
            }

            // Ora assegna serial mancanti e collega ai singoli invoice_items.
            foreach ($invoice->items as $item) {
                $this->assignForInvoiceItem($invoice, $item, $targetStatus, $connection, $warnings);
            }

            // Se la fattura è venduta, marca come sold tutti i serial già collegati.
            if ($targetStatus === 'sold') {
                ProductSerial::on($connection)
                    ->where('invoice_id', $invoice->id)
                    ->update(['status' => 'sold']);

                ProductSerial::on($connection)
                    ->where('invoice_id', $invoice->id)
                    ->whereNull('sold_at')
                    ->update(['sold_at' => now()]);
            }

            return $warnings;
        });
    }

    /**
     * @param array<int,string> $warnings
     */
    private function assignForInvoiceItem(Invoice $invoice, InvoiceItem $item, string $targetStatus, ?string $connection, array &$warnings): void
    {
        $productId = (int) $item->product_id;
        $needed = (int) $item->quantity;

        $hasAnySerials = ProductSerial::on($connection)
            ->where('product_id', $productId)
            ->exists();

        if (!$hasAnySerials) {
            return;
        }

        // Prima, collega a questo item i serial già riservati/venduti per la fattura e non ancora associati a invoice_item.
        $existingForInvoice = ProductSerial::on($connection)
            ->where('invoice_id', $invoice->id)
            ->where('product_id', $productId)
            ->whereNull('invoice_item_id')
            ->orderBy('id')
            ->limit($needed)
            ->lockForUpdate()
            ->get();

        foreach ($existingForInvoice as $serial) {
            $serial->invoice_item_id = $item->id;
            if ($targetStatus === 'sold') {
                $serial->status = 'sold';
                $serial->sold_at = $serial->sold_at ?? now();
            } else {
                // draft
                if ($serial->status !== 'sold') {
                    $serial->status = 'reserved';
                    $serial->sold_at = null;
                }
            }
            $serial->save();
        }

        $linkedCount = ProductSerial::on($connection)
            ->where('invoice_id', $invoice->id)
            ->where('invoice_item_id', $item->id)
            ->count();

        $missing = $needed - $linkedCount;
        if ($missing <= 0) {
            return;
        }

        // Poi, prendi serial disponibili e riservali/vendili.
        $available = ProductSerial::on($connection)
            ->where('product_id', $productId)
            ->where('status', 'available')
            ->whereNull('invoice_id')
            ->orderBy('id')
            ->limit($missing)
            ->lockForUpdate()
            ->get();

        foreach ($available as $serial) {
            $serial->invoice_id = $invoice->id;
            $serial->invoice_item_id = $item->id;
            $serial->status = $targetStatus;
            $serial->sold_at = $targetStatus === 'sold' ? ( $serial->sold_at ?? now() ) : null;
            $serial->save();
        }

        $assignedNow = $available->count();
        if ($assignedNow < $missing) {
            $warnings[] = "Serial mancanti per product_id {$productId}: richiesti {$missing}, trovati {$assignedNow}.";
        }
    }
}
