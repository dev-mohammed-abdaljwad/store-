<?php

namespace App\Domain\Store\DTOs;

class UpdateManufacturingOrderDTO
{
    /**
     * @param ManufacturingItemDTO[] $items مواد الخام المستخدمة
     */
    public function __construct(
        public readonly int     $orderId,
        public readonly int     $storeId,
        public readonly int     $updatedBy,
        public readonly int     $producedVariantId,
        public readonly float   $producedQuantity,
        public readonly string  $orderDate,
        public readonly ?string $orderNumber          = null,
        public readonly ?string $notes                = null,
        public readonly float   $additionalCosts      = 0,
        public readonly ?string $additionalCostsNotes = null,
        public readonly ?float  $salePrice            = null,
        public readonly array   $items                = [],
    ) {}
}
