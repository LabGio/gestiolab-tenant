<?php

namespace App\Services;

use App\Models\Product;
use App\Models\SupplierProductAlias;
use App\Models\SupplierUnmatchedProduct;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProductMatchingService
{
    public function confirmMatch(int $supplierId, string $description, int $productId, array $context = []): void
    {
        $normalized = $this->normalizeAliasDescription($description);
        if ($normalized === '') {
            return;
        }

        $cacheTtl = (int) config('fatturapa.product_matching.cache_ttl_seconds', 300);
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

    public function findOrCreateMatch(int $supplierId, string $description, array $context = []): ?int
    {
        $normalized = $this->normalizeAliasDescription($description);
        if ($normalized === '') {
            return null;
        }

        $threshold = (float) config('fatturapa.product_matching.threshold', 80);
        $cacheTtl = (int) config('fatturapa.product_matching.cache_ttl_seconds', 300);
        $cacheKey = $this->cacheKey($supplierId, $normalized);

        return DB::transaction(function () use ($supplierId, $normalized, $context, $threshold, $cacheTtl, $cacheKey): ?int {
            // 1) Exact alias lookup (cached)
            $aliasId = Cache::remember($cacheKey, $cacheTtl, function () use ($supplierId, $normalized) {
                return SupplierProductAlias::forSupplier($supplierId)
                    ->where('alias_description', $normalized)
                    ->value('id');
            });

            if ($aliasId) {
                /** @var SupplierProductAlias|null $alias */
                $alias = SupplierProductAlias::query()->lockForUpdate()->find($aliasId);
                if ($alias) {
                    $alias->confidence = (float) ($alias->confidence ?? 0) + 1;
                    $alias->save();
                    $alias->updateLastUsed();
                    Cache::forget($cacheKey);
                    return (int) $alias->product_id;
                }

                Cache::forget($cacheKey);
            }

            // 2) Fuzzy matching with existing products
            $potential = $this->findPotentialMatch($normalized);
            if ($potential && ($potential['confidence'] ?? 0) >= $threshold) {
                $productId = (int) $potential['product_id'];

                $alias = SupplierProductAlias::query()->create([
                    'supplier_id' => $supplierId,
                    'alias_description' => $normalized,
                    'product_id' => $productId,
                    'confidence' => (float) $potential['confidence'],
                    'last_used_at' => now(),
                ]);

                Cache::forget($cacheKey);
                return (int) $alias->product_id;
            }

            // 3) Persist unmatched for manual review + log
            Log::warning('Prodotto non matched', [
                'supplier_id' => $supplierId,
                'description' => $normalized,
                'context' => $context,
            ]);

            SupplierUnmatchedProduct::record($supplierId, $normalized, $context);

            return null;
        });
    }

    /**
     * @return array{product_id:int,confidence:float}|null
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
            'confidence' => round($best, 2),
        ];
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
        return 'supplier_product_alias:' . $supplierId . ':' . md5($normalizedDescription);
    }
}
