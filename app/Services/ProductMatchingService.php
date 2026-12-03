<?php

namespace App\Services;

use App\Models\ReceivedInvoice;
use App\Models\ReceivedInvoiceLine;
use App\Models\Product;
use App\Models\SupplierProductCodeAlias;
use App\Models\SupplierProductAlias;
use App\Models\SupplierUnmatchedProduct;
use App\Models\TenantFatturapaSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProductMatchingService
{
    public function matchReceivedInvoiceLine(ReceivedInvoice $invoice, ReceivedInvoiceLine $line): ProductMatchResult
    {
        $supplierId = (int) ($invoice->supplier_id ?? 0);

        if ($supplierId > 0) {
            $codeAliasMatch = $this->matchBySupplierCodeAlias($supplierId, $line);
            if ($codeAliasMatch) {
                return $codeAliasMatch;
            }
        }

        $globalCodeMatch = $this->matchByGlobalProductCode($line);
        if ($globalCodeMatch) {
            return $globalCodeMatch;
        }

        $description = trim((string) ($line->descrizione ?? ''));
        if ($supplierId > 0 && $description !== '') {
            $descriptionAliasMatch = $this->matchBySupplierDescriptionAlias($supplierId, $description);
            if ($descriptionAliasMatch) {
                return $descriptionAliasMatch;
            }
        }

        if ($description !== '') {
            $potential = $this->findPotentialMatch($this->normalizeAliasDescription($description));
            $threshold = (float) TenantFatturapaSettings::current()->product_match_threshold;

            if ($potential && ($potential['confidence'] ?? 0) >= $threshold) {
                $label = trim((string) ($potential['product_name'] ?? 'prodotto esistente'));

                return ProductMatchResult::suggestion(
                    (int) $potential['product_id'],
                    'Suggerimento da verificare: ' . $label . ' (' . number_format((float) $potential['confidence'], 2, ',', '.') . '% di similarita).',
                    (float) $potential['confidence'],
                );
            }

            if ($supplierId > 0) {
                SupplierUnmatchedProduct::record($supplierId, $this->normalizeAliasDescription($description), array_filter([
                    'received_invoice_id' => $invoice->id,
                    'received_invoice_line_id' => $line->id,
                    'invoice_number' => $invoice->invoice_number,
                    'product_code' => $line->product_code,
                    'product_code_type' => $line->product_code_type,
                    'suggested_product_id' => $potential['product_id'] ?? null,
                    'suggested_product_name' => $potential['product_name'] ?? null,
                    'suggested_confidence' => $potential['confidence'] ?? null,
                ], static fn ($value) => $value !== null && $value !== ''));
            }
        }

        if ($this->hasExternalCodes($line)) {
            return ProductMatchResult::none('Nessun aggancio automatico affidabile. Verifica il prodotto o crea un alias dal codice fornitore.');
        }

        return ProductMatchResult::none('Nessun aggancio automatico affidabile. Associa manualmente il prodotto.');
    }

    public function confirmLineMatch(ReceivedInvoice $invoice, ReceivedInvoiceLine $line, int $productId): void
    {
        $supplierId = (int) ($invoice->supplier_id ?? 0);

        DB::transaction(function () use ($supplierId, $invoice, $line, $productId): void {
            if ($supplierId > 0 && is_string($line->descrizione) && trim($line->descrizione) !== '') {
                $this->confirmMatch(
                    $supplierId,
                    (string) $line->descrizione,
                    $productId,
                    [
                        'received_invoice_id' => $invoice->id,
                        'received_invoice_line_id' => $line->id,
                    ]
                );
            }

            if ($supplierId > 0) {
                foreach ($this->extractExternalCodes($line) as $code) {
                    $this->confirmCodeMatch(
                        $supplierId,
                        (string) ($code['type'] ?? ''),
                        (string) ($code['value'] ?? ''),
                        $productId,
                        'manual',
                    );
                }
            }
        });
    }

    public function confirmMatch(int $supplierId, string $description, int $productId, array $context = []): void
    {
        $normalized = $this->normalizeAliasDescription($description);
        if ($normalized === '') {
            return;
        }

        $cacheTtl = (int) TenantFatturapaSettings::current()->product_match_cache_ttl;
        $cacheKey = $this->cacheKey($supplierId, $normalized);

        DB::transaction(function () use ($supplierId, $normalized, $productId, $context, $cacheKey, $cacheTtl): void {
            /** @var SupplierProductAlias $alias */
            $alias = SupplierProductAlias::query()->firstOrNew([
                'supplier_id' => $supplierId,
                'alias_description' => $normalized,
            ]);

            $alias->product_id = $productId;
            $alias->confidence = max((float) ($alias->confidence ?? 0), 100.00);
            $alias->last_used_at = now();
            $alias->save();

            // If it was previously logged as unmatched, clear it.
            try {
                SupplierUnmatchedProduct::query()
                    ->where('supplier_id', $supplierId)
                    ->where('description', $normalized)
                    ->where('status', SupplierUnmatchedProduct::STATUS_OPEN)
                    ->delete();
            } catch (\Throwable $e) {
                // ignore
            }

            Cache::forget($cacheKey);
            Cache::put($cacheKey, $alias->id, $cacheTtl);

            if (!empty($context)) {
                Log::info('Confermato match prodotto (manual)', [
                    'supplier_id' => $supplierId,
                    'description' => $normalized,
                    'product_id' => $productId,
                    'context' => $context,
                ]);
            }
        });
    }

    public function confirmCodeMatch(int $supplierId, string $codeType, string $codeValue, int $productId, string $source = 'manual'): void
    {
        $normalized = $this->normalizeProductCode($codeValue);
        if ($normalized === '') {
            return;
        }

        DB::transaction(function () use ($supplierId, $codeType, $codeValue, $normalized, $productId, $source): void {
            /** @var SupplierProductCodeAlias $alias */
            $alias = SupplierProductCodeAlias::query()->firstOrNew([
                'supplier_id' => $supplierId,
                'normalized_code' => $normalized,
            ]);

            $alias->code_type = trim($codeType) !== '' ? trim($codeType) : null;
            $alias->code_value = trim($codeValue);
            $alias->product_id = $productId;
            $alias->confidence = max((float) ($alias->confidence ?? 0), 100.00);
            $alias->source = $source;
            $alias->last_used_at = now();
            $alias->save();
        });
    }

    /**
     * @return Collection<int,array{id:int,name:string,sku:?string,confidence:float}>
     */
    public function suggestProductsForDescription(string $description, int $limit = 3): Collection
    {
        $normalizedDescription = $this->normalizeAliasDescription($description);
        if ($normalizedDescription === '') {
            return collect();
        }

        $tokens = $this->tokens($normalizedDescription);
        if (empty($tokens)) {
            return collect();
        }

        $candidates = Product::query()
            ->select(['id', 'name', 'sku', 'description'])
            ->where(function ($query) use ($tokens) {
                foreach ($tokens as $token) {
                    $query->orWhere('name', 'like', '%' . $token . '%')
                        ->orWhere('description', 'like', '%' . $token . '%');
                }
            })
            ->limit(40)
            ->get();

        return $candidates
            ->map(function (Product $product) use ($normalizedDescription): array {
                $name = $this->normalizeText((string) ($product->name ?? ''));
                $description = $this->normalizeText((string) ($product->description ?? ''));

                $confidence = $this->similarityPercent($normalizedDescription, $name);
                if ($description !== '') {
                    $confidence = max($confidence, $this->similarityPercent($normalizedDescription, trim($name . ' ' . $description)));
                }

                return [
                    'id' => (int) $product->id,
                    'name' => (string) $product->name,
                    'sku' => $product->sku,
                    'confidence' => round($confidence, 2),
                ];
            })
            ->sortByDesc('confidence')
            ->take(max(1, $limit))
            ->values();
    }

    public function resolveUnmatchedProduct(SupplierUnmatchedProduct $unmatched, int $productId): void
    {
        $supplierId = (int) $unmatched->supplier_id;
        $description = trim((string) $unmatched->description);
        $context = is_array($unmatched->sample_context ?? null) ? $unmatched->sample_context : [];

        DB::transaction(function () use ($unmatched, $supplierId, $description, $context, $productId): void {
            $unmatched->markResolved($productId);

            if ($supplierId > 0 && $description !== '') {
                $this->confirmMatch($supplierId, $description, $productId, $context);
            }

            $codeValue = trim((string) ($context['product_code'] ?? ''));
            if ($supplierId > 0 && $codeValue !== '') {
                $this->confirmCodeMatch(
                    $supplierId,
                    (string) ($context['product_code_type'] ?? ''),
                    $codeValue,
                    $productId,
                    'review_confirmed',
                );
            }

            $lineId = $context['received_invoice_line_id'] ?? null;
            if (is_numeric($lineId)) {
                /** @var ReceivedInvoiceLine|null $line */
                $line = ReceivedInvoiceLine::query()->find((int) $lineId);
                if ($line) {
                    $line->product_id = $productId;
                    $line->match_strategy = ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_CONFIRMED;
                    $line->match_confidence = 100;
                    $line->match_explanation = 'Prodotto confermato dalla coda dei non agganciati.';

                    $qty = $line->quantita !== null ? round((float) $line->quantita, 3) : null;
                    if (($line->inventory_mode ?? 'auto') === 'auto' && $qty !== null && $qty > 0) {
                        $line->inventory_qty = $qty;
                        $line->inventory_enabled = true;
                    }

                    $line->save();
                }
            }
        });
    }

    public function ignoreUnmatchedProduct(SupplierUnmatchedProduct $unmatched): void
    {
        $context = is_array($unmatched->sample_context ?? null) ? $unmatched->sample_context : [];

        DB::transaction(function () use ($unmatched, $context): void {
            $lineId = $context['received_invoice_line_id'] ?? null;
            if (is_numeric($lineId)) {
                /** @var ReceivedInvoiceLine|null $line */
                $line = ReceivedInvoiceLine::query()->find((int) $lineId);
                if ($line && !$line->product_id) {
                    $line->inventory_enabled = false;
                    $line->inventory_qty = null;
                    $line->match_strategy = ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_UNASSIGNED;
                    $line->match_confidence = null;
                    $line->match_explanation = 'Riga esclusa dalla coda review: non gestita come prodotto di magazzino.';
                    $line->save();
                }
            }

            $unmatched->markIgnored();
        });
    }

    /**
     * @return array<int,array{type:string,value:string,normalized:string,label:string}>
     */
    public function extractExternalCodesForLine(ReceivedInvoiceLine $line): array
    {
        return $this->extractExternalCodes($line);
    }

    /**
     * @return array{product_id:int,product_name:string,confidence:float}|null
     */
    protected function findPotentialMatch(string $normalizedDescription): ?array
    {
        $tokens = $this->tokens($normalizedDescription);
        if (empty($tokens)) {
            return null;
        }

        $query = Product::query()->select(['id', 'name', 'description']);
        $query->where(function ($q) use ($tokens) {
            foreach ($tokens as $t) {
                $q->orWhere('name', 'like', '%' . $t . '%')
                    ->orWhere('description', 'like', '%' . $t . '%');
            }
        });

        $candidates = $query->limit(60)->get();
        if ($candidates->isEmpty()) {
            return null;
        }

        foreach ($candidates as $candidate) {
            if ($this->normalizeText((string) ($candidate->description ?? '')) === $normalizedDescription) {
                return [
                    'product_id' => (int) $candidate->id,
                    'confidence' => 100.00,
                ];
            }
        }

        $bestProductId = null;
        $best = 0.0;

        foreach ($candidates as $p) {
            $name = $this->normalizeText((string) ($p->name ?? ''));
            $desc = $this->normalizeText((string) ($p->description ?? ''));

            $score = $this->similarityPercent($normalizedDescription, $name);
            if ($desc !== '') {
                $score = max(
                    $score,
                    $this->similarityPercent($normalizedDescription, $desc),
                    $this->similarityPercent($normalizedDescription, trim($name . ' ' . $desc)),
                );
            }

            if ($score > $best) {
                $best = $score;
                $bestProductId = (int) $p->id;
            }
        }

        if ($bestProductId === null) {
            return null;
        }

        return [
            'product_id' => $bestProductId,
            'product_name' => (string) optional($candidates->firstWhere('id', $bestProductId))->name,
            'confidence' => round($best, 2),
        ];
    }

    private function matchBySupplierCodeAlias(int $supplierId, ReceivedInvoiceLine $line): ?ProductMatchResult
    {
        foreach ($this->extractExternalCodes($line) as $code) {
            $normalized = (string) ($code['normalized'] ?? '');
            if ($normalized === '') {
                continue;
            }

            /** @var SupplierProductCodeAlias|null $alias */
            $alias = SupplierProductCodeAlias::query()
                ->forSupplier($supplierId)
                ->where('normalized_code', $normalized)
                ->first();

            if (!$alias) {
                continue;
            }

            $alias->confidence = min(100.0, (float) ($alias->confidence ?? 100));
            $alias->updateLastUsed();

            $label = trim((string) ($code['label'] ?? $code['value'] ?? ''));

            return ProductMatchResult::matched(
                (int) $alias->product_id,
                ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_CODE_ALIAS,
                'Agganciato dal codice articolo del fornitore: ' . $label . '.',
                (float) ($alias->confidence ?? 100),
            );
        }

        return null;
    }

    private function matchByGlobalProductCode(ReceivedInvoiceLine $line): ?ProductMatchResult
    {
        foreach ($this->extractExternalCodes($line) as $code) {
            $rawValue = trim((string) ($code['value'] ?? ''));
            if ($rawValue === '') {
                continue;
            }

            /** @var Product|null $skuProduct */
            $skuProduct = Product::query()->where('sku', $rawValue)->first();
            if ($skuProduct) {
                return ProductMatchResult::matched(
                    (int) $skuProduct->id,
                    ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_SKU,
                    'Agganciato da SKU prodotto: ' . $rawValue . '.',
                );
            }

            /** @var Product|null $barcodeProduct */
            $barcodeProduct = Product::query()->where('barcode', $rawValue)->first();
            if ($barcodeProduct) {
                return ProductMatchResult::matched(
                    (int) $barcodeProduct->id,
                    ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_BARCODE,
                    'Agganciato da barcode prodotto: ' . $rawValue . '.',
                );
            }
        }

        return null;
    }

    private function matchBySupplierDescriptionAlias(int $supplierId, string $description): ?ProductMatchResult
    {
        $normalized = $this->normalizeAliasDescription($description);
        if ($normalized === '') {
            return null;
        }

        $cacheTtl = (int) TenantFatturapaSettings::current()->product_match_cache_ttl;
        $cacheKey = $this->cacheKey($supplierId, $normalized);
        $aliasId = Cache::remember($cacheKey, $cacheTtl, function () use ($supplierId, $normalized) {
            return SupplierProductAlias::forSupplier($supplierId)
                ->where('alias_description', $normalized)
                ->value('id');
        });

        if (!$aliasId) {
            return null;
        }

        /** @var SupplierProductAlias|null $alias */
        $alias = SupplierProductAlias::query()->lockForUpdate()->find($aliasId);
        if (!$alias) {
            Cache::forget($cacheKey);

            return null;
        }

        $alias->confidence = min(100.0, (float) ($alias->confidence ?? 0) + 1);
        $alias->save();
        $alias->updateLastUsed();
        Cache::forget($cacheKey);

        return ProductMatchResult::matched(
            (int) $alias->product_id,
            ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_DESCRIPTION_ALIAS,
            'Agganciato da descrizione gia confermata per questo fornitore.',
            (float) ($alias->confidence ?? 100),
        );
    }

    private function similarityPercent(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }
        similar_text($a, $b, $percent);
        return (float) $percent;
    }

    private function normalizeAliasDescription(string $value): string
    {
        return $this->normalizeText($value);
    }

    private function normalizeProductCode(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $value = mb_strtoupper($value);
        $value = preg_replace('/[^A-Z0-9]+/u', '', $value) ?: '';

        return trim($value);
    }

    private function normalizeText(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/\s+/u', ' ', $value) ?: '';
        $value = mb_strtolower($value);

        return trim($value);
    }

    /**
     * @return string[]
     */
    private function tokens(string $normalized): array
    {
        $words = preg_split('/\s+/u', $normalized) ?: [];
        $words = array_values(array_filter($words, fn ($w) => is_string($w) && mb_strlen($w) >= 3));

        // Limit tokens to keep query small
        return array_slice($words, 0, 4);
    }

    private function cacheKey(int $supplierId, string $normalizedDescription): string
    {
        return 'supplier_product_alias:' . app(TenantContext::class)->current()->getKey() . ':' . $supplierId . ':' . md5($normalizedDescription);
    }

    private function hasExternalCodes(ReceivedInvoiceLine $line): bool
    {
        return !empty($this->extractExternalCodes($line));
    }

    /**
     * @return array<int,array{type:string,value:string,normalized:string,label:string}>
     */
    private function extractExternalCodes(ReceivedInvoiceLine $line): array
    {
        $codes = [];

        $pushCode = function (?string $type, ?string $value) use (&$codes): void {
            $value = trim((string) $value);
            if ($value === '') {
                return;
            }

            $type = trim((string) $type);
            $normalized = $this->normalizeProductCode($value);
            if ($normalized === '') {
                return;
            }

            $key = $normalized;
            if (isset($codes[$key])) {
                return;
            }

            $label = trim(($type !== '' ? $type . ' ' : '') . $value);
            $codes[$key] = [
                'type' => $type,
                'value' => $value,
                'normalized' => $normalized,
                'label' => $label,
            ];
        };

        $pushCode($line->product_code_type, $line->product_code);

        $meta = is_array($line->meta ?? null) ? $line->meta : [];
        foreach (($meta['codici_articolo'] ?? []) as $code) {
            if (!is_array($code)) {
                continue;
            }

            $pushCode((string) ($code['tipo'] ?? ''), (string) ($code['valore'] ?? ''));
        }

        return array_values($codes);
    }
}
