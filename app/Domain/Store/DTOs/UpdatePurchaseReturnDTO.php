<?php

namespace App\Domain\Store\DTOs;

final class UpdatePurchaseReturnDTO
{
    /** @param \App\Domain\Store\DTOs\ReturnItemDTO[] $items */
    public function __construct(
        public readonly int $returnId,
        public readonly int $storeId,
        public readonly int $supplierId,
        public readonly ?int $purchaseInvoiceId,
        public readonly array $items,
        public readonly float $refundAmount,
        public readonly int $updatedBy,
        public readonly string $returnNumber,
        public readonly string $returnDate,
        public readonly ?string $notes = null,
    ) {}

    public static function fromArray(array $data, int $returnId, int $storeId, int $updatedBy): self
    {
        $items = array_map(
            fn(array $i) => new \App\Domain\Store\DTOs\ReturnItemDTO(
                variantId: (int) $i['variant_id'],
                quantity: (float) $i['quantity'],
                unitPrice: (float) $i['unit_price'],
            ),
            $data['items'] ?? []
        );

        return new self(
            returnId: $returnId,
            storeId: $storeId,
            supplierId: (int) $data['supplier_id'],
            purchaseInvoiceId: isset($data['purchase_invoice_id']) ? (int) $data['purchase_invoice_id'] : null,
            items: $items,
            refundAmount: (float) ($data['refund_amount'] ?? 0),
            updatedBy: $updatedBy,
            returnNumber: $data['return_number'],
            returnDate: $data['return_date'] ?? date('Y-m-d'),
            notes: $data['notes'] ?? null,
        );
    }
}
