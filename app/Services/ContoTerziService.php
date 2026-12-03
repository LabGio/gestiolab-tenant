<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Ddt;
use App\Models\InboundDdt;
use App\Models\InboundDdtItem;
use App\Models\ProcessingType;
use App\Models\Product;
use App\Models\ThirdPartyPriceList;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContoTerziService
{
    public function getPrezzoLavorazione(
        int $principalCustomerId,
        int $productId,
        int|string|null $processingType = null,
        $date = null,
        bool $strict = false
    ): ?ThirdPartyPriceList {
        $referenceDate = $date ? Carbon::parse($date)->toDateString() : now()->toDateString();

        $baseQuery = ThirdPartyPriceList::query()
            ->where('principal_customer_id', $principalCustomerId)
            ->where('product_id', $productId)
            ->where(function ($query) use ($referenceDate) {
                $query->whereNull('valid_from')->orWhereDate('valid_from', '<=', $referenceDate);
            })
            ->where(function ($query) use ($referenceDate) {
                $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $referenceDate);
            });

        $priceList = null;
        if (!empty($processingType)) {
            if (is_numeric($processingType)) {
                $processingTypeId = (int) $processingType;
                $priceList = (clone $baseQuery)
                    ->where('processing_type_id', $processingTypeId)
                    ->orderByRaw('COALESCE(valid_from, ?) DESC', ['1900-01-01'])
                    ->first();
            } else {
                $priceList = (clone $baseQuery)
                    ->where('processing_type', (string) $processingType)
                    ->orderByRaw('COALESCE(valid_from, ?) DESC', ['1900-01-01'])
                    ->first();
            }
        }

        if (!$priceList) {
            $priceList = (clone $baseQuery)
                ->whereNull('processing_type_id')
                ->whereNull('processing_type')
                ->orderByRaw('COALESCE(valid_from, ?) DESC', ['1900-01-01'])
                ->first();
        }

        if (!$priceList && $strict) {
            throw ValidationException::withMessages([
                'price_list' => 'Prezzo di lavorazione non trovato per articolo/committente.',
            ]);
        }

        return $priceList;
    }

    public function aggiornaListino(
        int $principalCustomerId,
        int $productId,
        ?int $processingTypeId,
        float $price,
        $validFrom = null,
        $validTo = null,
        ?string $currency = 'EUR',
        ?string $notes = null
    ): ThirdPartyPriceList {
        $processingTypeName = null;
        if ($processingTypeId) {
            $processingTypeName = ProcessingType::query()->where('id', $processingTypeId)->value('name');
        }

        return ThirdPartyPriceList::updateOrCreate(
            [
                'principal_customer_id' => $principalCustomerId,
                'product_id' => $productId,
                'processing_type_id' => $processingTypeId,
                'valid_from' => $validFrom,
            ],
            [
                'processing_type' => $processingTypeName,
                'unit_price' => $price,
                'currency' => $currency ?: 'EUR',
                'valid_to' => $validTo,
                'notes' => $notes,
            ]
        );
    }

    public function creaDdtCarico(int $principalCustomerId, string $documentNumber, $date, array $rows, ?string $notes = null): InboundDdt
    {
        $documentNumber = trim($documentNumber);
        if ($documentNumber === '') {
            throw ValidationException::withMessages([
                'document_number' => 'Inserire il numero del DDT del committente.',
            ]);
        }
        if (empty($rows)) {
            throw ValidationException::withMessages([
                'rows' => 'Inserire almeno una riga nel DDT di carico.',
            ]);
        }

        $principal = Customer::find($principalCustomerId);
        if (!$principal) {
            throw ValidationException::withMessages([
                'principal_customer_id' => 'Committente non valido.',
            ]);
        }

        try {
            return DB::transaction(function () use ($principalCustomerId, $documentNumber, $date, $rows, $notes) {
                $inbound = InboundDdt::create([
                    'document_number' => $documentNumber,
                    'document_date' => Carbon::parse($date)->toDateString(),
                    'principal_customer_id' => $principalCustomerId,
                    'status' => 'open',
                    'notes' => $notes,
                    'created_by' => Auth::id(),
                ]);

                foreach ($rows as $row) {
                    $productId = (int) ($row['product_id'] ?? 0);
                    $quantity = (float) ($row['quantity'] ?? 0);
                    if ($productId <= 0 || $quantity <= 0) {
                        throw ValidationException::withMessages([
                            'rows' => 'Ogni riga deve avere prodotto valido e quantità positiva.',
                        ]);
                    }

                    Product::findOrFail($productId);

                    $inbound->items()->create([
                        'product_id' => $productId,
                        'quantity' => $quantity,
                        'batch' => $row['batch'] ?? null,
                        'line_notes' => $row['line_notes'] ?? null,
                    ]);
                }

                return $inbound;
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062
                && str_contains((string) ($exception->errorInfo[2] ?? ''), 'inbound_ddts_principal_year_number_unique')) {
                throw ValidationException::withMessages([
                    'document_number' => 'Questo DDT è già stato registrato per il committente e l’anno indicati.',
                ]);
            }

            throw $exception;
        }
    }

    public function preparaRigaScarico(int $inboundDdtId, int $productId, float $quantity, ?int $processingTypeId = null, $date = null): array
    {
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'La quantità deve essere positiva.',
            ]);
        }

        $inbound = InboundDdt::with('principalCustomer')->findOrFail($inboundDdtId);
        $availability = $this->getDisponibilitaPerArticolo($inboundDdtId, $productId);

        if ($quantity > $availability['available']) {
            throw ValidationException::withMessages([
                'quantity' => 'Quantità richiesta superiore alla disponibilità residua.',
            ]);
        }

        $priceList = $this->getPrezzoLavorazione(
            (int) $inbound->principal_customer_id,
            $productId,
            $processingTypeId,
            $date,
            false
        );

        $resolvedTypeName = null;
        if ($processingTypeId) {
            $resolvedTypeName = ProcessingType::query()->where('id', $processingTypeId)->value('name');
        }
        if (!$resolvedTypeName && $priceList && $priceList->processingType) {
            $resolvedTypeName = $priceList->processingType->name;
        }
        if (!$resolvedTypeName) {
            $resolvedTypeName = $priceList?->processing_type;
        }

        return [
            'product_id' => $productId,
            'quantity' => $quantity,
            'price' => $priceList ? (float) $priceList->unit_price : null,
            'processing_type' => $resolvedTypeName,
            'processing_type_id' => $processingTypeId ?: ($priceList?->processing_type_id),
            'third_party_price_list_id' => $priceList?->id,
        ];
    }

    public function validaScarico(int $inboundDdtId, array $rows, bool $strictPrice = false): void
    {
        if (empty($rows)) {
            throw ValidationException::withMessages([
                'rows' => 'Inserire almeno una riga di scarico.',
            ]);
        }

        foreach ($rows as $row) {
            $prepared = $this->preparaRigaScarico(
                $inboundDdtId,
                (int) ($row['product_id'] ?? 0),
                (float) ($row['quantity'] ?? 0),
                isset($row['processing_type_id']) ? (int) $row['processing_type_id'] : null,
                $row['date'] ?? null
            );

            if ($strictPrice && $prepared['price'] === null) {
                throw ValidationException::withMessages([
                    'rows' => 'Prezzo non trovato per una o più righe di scarico.',
                ]);
            }
        }
    }

    public function registraScarico(
        int $inboundDdtId,
        int $recipientCustomerId,
        $date,
        array $rows,
        array $extraDdtData = [],
        bool $strictPrice = false
    ): Ddt {
        return DB::transaction(function () use ($inboundDdtId, $recipientCustomerId, $date, $rows, $extraDdtData, $strictPrice) {
            $this->validaScarico($inboundDdtId, $rows, $strictPrice);

            $inbound = InboundDdt::with('principalCustomer')->findOrFail($inboundDdtId);
            Customer::findOrFail($recipientCustomerId);

            $ddt = Ddt::create([
                'customer_id' => $recipientCustomerId,
                'shipping_address_id' => $extraDdtData['shipping_address_id'] ?? null,
                'ddt_date' => Carbon::parse($date)->toDateString(),
                'status' => $extraDdtData['status'] ?? 'draft',
                'packages_count' => $extraDdtData['packages_count'] ?? null,
                'goods_appearance' => $extraDdtData['goods_appearance'] ?? null,
                'transportation_method' => $extraDdtData['transportation_method'] ?? null,
                'freight_type' => $extraDdtData['freight_type'] ?? null,
                'reason' => $extraDdtData['reason'] ?? null,
                'driver_signature' => $extraDdtData['driver_signature'] ?? null,
                'recipient_signature' => $extraDdtData['recipient_signature'] ?? null,
                'notes' => $extraDdtData['notes'] ?? null,
                'ddt_type' => 'third_party_outbound',
                'inbound_ddt_id' => $inbound->id,
                'principal_customer_id' => $inbound->principal_customer_id,
                'total' => 0,
            ]);

            $total = 0;
            foreach ($rows as $row) {
                $prepared = $this->preparaRigaScarico(
                    $inboundDdtId,
                    (int) $row['product_id'],
                    (float) $row['quantity'],
                    isset($row['processing_type_id']) ? (int) $row['processing_type_id'] : null,
                    $date
                );

                $finalPrice = array_key_exists('price', $row) && $row['price'] !== null && $row['price'] !== ''
                    ? (float) $row['price']
                    : $prepared['price'];

                if ($finalPrice === null && $strictPrice) {
                    throw ValidationException::withMessages([
                        'rows' => 'Prezzo non disponibile per una o più righe.',
                    ]);
                }

                $finalPrice = (float) ($finalPrice ?? 0);
                $quantity = (float) $prepared['quantity'];
                $subtotal = $finalPrice * $quantity;
                $total += $subtotal;

                $sourcePrice = $prepared['price'];
                $manuallyOverridden = $sourcePrice !== null && abs($sourcePrice - $finalPrice) > 0.00001;

                $product = Product::findOrFail((int) $prepared['product_id']);

                $ddt->items()->create([
                    'product_id' => $prepared['product_id'],
                    'nameproduct' => mb_substr((string) ($product->name ?? ''), 0, 100),
                    'description' => $row['description'] ?? $product->description,
                    'sku' => $row['sku'] ?? $product->sku,
                    'barcode' => $row['barcode'] ?? $product->barcode,
                    'quantity' => $quantity,
                    'price' => $finalPrice,
                    'vat_rate' => $row['vat_rate'] ?? $product->vat_rate ?? 22,
                    'subtotal' => $subtotal,
                    'processing_type' => $prepared['processing_type'],
                    'processing_type_id' => $prepared['processing_type_id'],
                    'third_party_price_list_id' => $prepared['third_party_price_list_id'],
                    'price_manually_overridden' => $manuallyOverridden,
                ]);
            }

            $ddt->update(['total' => $total]);
            $this->aggiornaStatoCaricoSeCompletato($inbound->id);

            return $ddt;
        });
    }

    public function getDisponibilitaPerArticolo(int $inboundDdtId, int $productId): array
    {
        $loaded = (float) InboundDdtItem::query()
            ->where('inbound_ddt_id', $inboundDdtId)
            ->where('product_id', $productId)
            ->sum('quantity');

        $unloaded = (float) DB::table('ddt_items')
            ->join('ddts', 'ddts.id', '=', 'ddt_items.ddt_id')
            ->where('ddt_items.tenant_id', app(TenantContext::class)->current()->getKey())
            ->where('ddts.ddt_type', 'third_party_outbound')
            ->where('ddts.inbound_ddt_id', $inboundDdtId)
            ->where('ddt_items.product_id', $productId)
            ->sum('ddt_items.quantity');

        return [
            'loaded' => $loaded,
            'unloaded' => $unloaded,
            'available' => max(0, $loaded - $unloaded),
        ];
    }

    public function getInboundAvailability(int $inboundDdtId)
    {
        $rows = InboundDdtItem::query()
            ->with('product')
            ->where('inbound_ddt_id', $inboundDdtId)
            ->get();

        return $rows->map(function (InboundDdtItem $item) use ($inboundDdtId) {
            $availability = $this->getDisponibilitaPerArticolo($inboundDdtId, (int) $item->product_id);

            return [
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name,
                'loaded_quantity' => (float) $availability['loaded'],
                'unloaded_quantity' => (float) $availability['unloaded'],
                'available_quantity' => (float) $availability['available'],
            ];
        })->values();
    }

    public function aggiornaStatoCaricoSeCompletato(int $inboundDdtId): void
    {
        $inbound = InboundDdt::find($inboundDdtId);
        if (!$inbound) {
            return;
        }

        $hasResidual = InboundDdtItem::query()
            ->where('inbound_ddt_id', $inboundDdtId)
            ->get()
            ->contains(function (InboundDdtItem $item) use ($inboundDdtId) {
                return $this->getDisponibilitaPerArticolo($inboundDdtId, (int) $item->product_id)['available'] > 0;
            });

        $inbound->status = $hasResidual ? 'open' : 'completed';
        $inbound->save();
    }
}
