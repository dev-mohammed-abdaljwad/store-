<?php

namespace App\Domain\Store\DTOs;

class ManufacturingItemDTO
{
    public function __construct(
        public readonly int   $variantId,
        public readonly float $quantity,
        public readonly float $unitCost,
    ) {}
}
