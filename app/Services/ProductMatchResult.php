<?php

namespace App\Services;

class ProductMatchResult
{
    public function __construct(
        public bool $matched,
        public ?int $productId,
        public string $strategy,
        public ?float $confidence,
        public string $explanation,
        public bool $shouldPersistAlias = false,
    ) {
    }

    public static function matched(
        int $productId,
        string $strategy,
        string $explanation,
        ?float $confidence = 100.0,
        bool $shouldPersistAlias = false,
    ): self {
        return new self(true, $productId, $strategy, $confidence, $explanation, $shouldPersistAlias);
    }

    public static function suggestion(
        int $productId,
        string $explanation,
        ?float $confidence = null,
    ): self {
        return new self(false, $productId, 'fuzzy_suggestion', $confidence, $explanation, false);
    }

    public static function none(string $explanation): self
    {
        return new self(false, null, 'none', null, $explanation, false);
    }
}
