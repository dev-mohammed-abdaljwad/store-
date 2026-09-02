<?php

namespace App\Services;

use App\Domain\Store\DTOs\CreateManufacturingOrderDTO;
use App\Domain\Store\DTOs\UpdateManufacturingOrderDTO;
use App\Domain\Store\Enums\CashTransactionType;
use App\Domain\Store\Enums\StockMovementType;
use App\Models\CashTransaction;
use App\Models\ManufacturingOrder;
use App\Models\ManufacturingOrderItem;
use App\Models\ProductBomItem;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManufacturingService
{
    public function __construct(private CacheService $cacheService) {}

    // ── Create ───────────────────────────────────────────────────

    public function create(CreateManufacturingOrderDTO $dto): ManufacturingOrder
    {
        return DB::transaction(function () use ($dto) {

            // ── Step 1: تحقق من variant المنتج النهائي ──────────
            $producedVariant = ProductVariant::where('store_id', $dto->storeId)
                ->with('product:id,name')
                ->findOrFail($dto->producedVariantId);

            // ── Step 2: تحقق من توفر المواد الخام وجمع بياناتها ─
            $rawMaterials = [];
            foreach ($dto->items as $item) {
                $variant = ProductVariant::where('store_id', $dto->storeId)
                    ->with('product:id,name')
                    ->findOrFail($item->variantId);

                $currentStock = $variant->current_stock;
                if ($currentStock < $item->quantity) {
                    throw ValidationException::withMessages([
                        'items' => "المخزون غير كافٍ للمادة \"{$variant->product?->name} - {$variant->name}\". المتاح: {$currentStock}، المطلوب: {$item->quantity}",
                    ]);
                }

                $rawMaterials[] = [
                    'variant'   => $variant,
                    'quantity'  => $item->quantity,
                    'unit_cost' => $item->unitCost,
                ];
            }

            // ── Step 3: حساب التكاليف ────────────────────────────
            // تكلفة المواد الخام فقط
            $materialsCost = round(array_sum(
                array_map(fn($m) => $m['quantity'] * $m['unit_cost'], $rawMaterials)
            ), 2);

            // إجمالي التكلفة = مواد + مصاريف إضافية
            $productionCost = round($materialsCost + $dto->additionalCosts, 2);

            // تكلفة الوحدة الواحدة
            $unitCost = $dto->producedQuantity > 0
                ? round($productionCost / $dto->producedQuantity, 4)
                : 0;

            // ── Step 4: إنشاء أمر التصنيع ─────────────────────
            $order = ManufacturingOrder::create([
                'store_id'               => $dto->storeId,
                'order_number'           => $dto->orderNumber,
                'order_date'             => $dto->orderDate,
                'notes'                  => $dto->notes,
                'status'                 => 'confirmed',
                'produced_product_id'    => $producedVariant->product_id,
                'produced_variant_id'    => $producedVariant->id,
                'produced_product_name'  => $producedVariant->product?->name ?? '',
                'produced_variant_name'  => $producedVariant->name,
                'produced_quantity'      => $dto->producedQuantity,
                'materials_cost'         => $materialsCost,
                'additional_costs'       => $dto->additionalCosts,
                'additional_costs_notes' => $dto->additionalCostsNotes,
                'production_cost'        => $productionCost,
                'unit_cost'              => $unitCost,
                'sale_price'             => $dto->salePrice,
                'created_by'             => $dto->createdBy,
            ]);

            // ── Step 5: حفظ البنود + خصم المواد الخام من المخزون
            $affectedProductIds = [(int) $producedVariant->product_id];

            foreach ($rawMaterials as $material) {
                $variant = $material['variant'];

                ManufacturingOrderItem::create([
                    'order_id'     => $order->id,
                    'product_id'   => $variant->product_id,
                    'variant_id'   => $variant->id,
                    'product_name' => $variant->product?->name ?? '',
                    'variant_name' => $variant->name,
                    'quantity'     => $material['quantity'],
                    'unit_cost'    => $material['unit_cost'],
                    'total_cost'   => round($material['quantity'] * $material['unit_cost'], 2),
                ]);

                // خصم المادة الخام من المخزون (OUT)
                StockMovement::create([
                    'store_id'       => $dto->storeId,
                    'product_id'     => $variant->product_id,
                    'variant_id'     => $variant->id,
                    'type'           => StockMovementType::OUT,
                    'quantity'       => $material['quantity'],
                    'reference_type' => 'manufacturing_order',
                    'reference_id'   => $order->id,
                    'notes'          => "تصنيع - أمر رقم {$order->id}",
                    'created_by'     => $dto->createdBy,
                ]);

                $affectedProductIds[] = (int) $variant->product_id;
            }

            // ── Step 6: إضافة المنتج النهائي للمخزون (IN) ────────
            StockMovement::create([
                'store_id'       => $dto->storeId,
                'product_id'     => $producedVariant->product_id,
                'variant_id'     => $producedVariant->id,
                'type'           => StockMovementType::IN,
                'quantity'       => $dto->producedQuantity,
                'reference_type' => 'manufacturing_order',
                'reference_id'   => $order->id,
                'notes'          => "إنتاج - أمر تصنيع رقم {$order->id}",
                'created_by'     => $dto->createdBy,
            ]);

            // ── Step 7: تسجيل المصاريف الإضافية كخروج نقدي ──────
            if ($dto->additionalCosts > 0) {
                CashTransaction::create([
                    'store_id'         => $dto->storeId,
                    'type'             => CashTransactionType::OUT,
                    'amount'           => $dto->additionalCosts,
                    'reference_type'   => 'manufacturing_order',
                    'reference_id'     => $order->id,
                    'description'      => $dto->additionalCostsNotes
                        ? "مصاريف تصنيع - {$dto->additionalCostsNotes} - أمر رقم {$order->id}"
                        : "مصاريف تصنيع - أمر رقم {$order->id}",
                    'transaction_date' => today(),
                    'created_by'       => $dto->createdBy,
                ]);
            }

            // ── Step 8: تحديث purchase_price وsale_price ────────
            $variantUpdates = ['purchase_price' => $unitCost];
            if ($dto->salePrice !== null) {
                $variantUpdates['sale_price'] = $dto->salePrice;
            }
            $producedVariant->update($variantUpdates);

            // ── Invalidate cache ─────────────────────────────────
            $this->cacheService->invalidateStock(
                storeId: $dto->storeId,
                productIds: array_unique($affectedProductIds),
            );
            $this->cacheService->invalidateProductsDropdown($dto->storeId);
            if ($dto->additionalCosts > 0) {
                $this->cacheService->invalidateCashBalance($dto->storeId);
            }

            return $order->load('items');
        });
    }

    // ── Update ──────────────────────────────────────────────────

    public function update(UpdateManufacturingOrderDTO $dto): ManufacturingOrder
    {
        return DB::transaction(function () use ($dto) {

            $order = ManufacturingOrder::where('store_id', $dto->storeId)
                ->with('items')
                ->findOrFail($dto->orderId);

            if ($order->isCancelled()) {
                throw ValidationException::withMessages([
                    'order' => 'لا يمكن تعديل أمر تصنيع ملغي.',
                ]);
            }

            // ── Step 1: حذف الحركات القديمة ─────────────────────
            $oldProductIds = $order->items->pluck('product_id')->map(fn($id) => (int) $id)->all();
            $oldProductIds[] = (int) $order->produced_product_id;

            $order->items()->delete();

            StockMovement::where('reference_type', 'manufacturing_order')
                ->where('reference_id', $order->id)
                ->delete();

            CashTransaction::where('reference_type', 'manufacturing_order')
                ->where('reference_id', $order->id)
                ->delete();

            // ── Step 2: تحقق من variant المنتج النهائي ───────────
            $producedVariant = ProductVariant::where('store_id', $dto->storeId)
                ->with('product:id,name')
                ->findOrFail($dto->producedVariantId);

            // ── Step 3: تحقق من توفر المواد الخام ────────────────
            $rawMaterials = [];
            foreach ($dto->items as $item) {
                $variant = ProductVariant::where('store_id', $dto->storeId)
                    ->with('product:id,name')
                    ->findOrFail($item->variantId);

                $currentStock = $variant->current_stock;
                if ($currentStock < $item->quantity) {
                    throw ValidationException::withMessages([
                        'items' => "المخزون غير كافٍ للمادة \"{$variant->product?->name} - {$variant->name}\". المتاح: {$currentStock}، المطلوب: {$item->quantity}",
                    ]);
                }

                $rawMaterials[] = [
                    'variant'   => $variant,
                    'quantity'  => $item->quantity,
                    'unit_cost' => $item->unitCost,
                ];
            }

            // ── Step 4: حساب التكاليف ────────────────────────────
            $materialsCost = round(array_sum(
                array_map(fn($m) => $m['quantity'] * $m['unit_cost'], $rawMaterials)
            ), 2);

            $productionCost = round($materialsCost + $dto->additionalCosts, 2);

            $unitCost = $dto->producedQuantity > 0
                ? round($productionCost / $dto->producedQuantity, 4)
                : 0;

            // ── Step 5: تحديث أمر التصنيع ────────────────────────
            $order->update([
                'order_number'           => $dto->orderNumber,
                'order_date'             => $dto->orderDate,
                'notes'                  => $dto->notes,
                'produced_product_id'    => $producedVariant->product_id,
                'produced_variant_id'    => $producedVariant->id,
                'produced_product_name'  => $producedVariant->product?->name ?? '',
                'produced_variant_name'  => $producedVariant->name,
                'produced_quantity'      => $dto->producedQuantity,
                'materials_cost'         => $materialsCost,
                'additional_costs'       => $dto->additionalCosts,
                'additional_costs_notes' => $dto->additionalCostsNotes,
                'production_cost'        => $productionCost,
                'unit_cost'              => $unitCost,
                'sale_price'             => $dto->salePrice,
            ]);

            // ── Step 6: حفظ البنود الجديدة + خصم المواد الخام ────
            $affectedProductIds = array_merge($oldProductIds, [(int) $producedVariant->product_id]);

            foreach ($rawMaterials as $material) {
                $variant = $material['variant'];

                ManufacturingOrderItem::create([
                    'order_id'     => $order->id,
                    'product_id'   => $variant->product_id,
                    'variant_id'   => $variant->id,
                    'product_name' => $variant->product?->name ?? '',
                    'variant_name' => $variant->name,
                    'quantity'     => $material['quantity'],
                    'unit_cost'    => $material['unit_cost'],
                    'total_cost'   => round($material['quantity'] * $material['unit_cost'], 2),
                ]);

                // خصم المادة الخام من المخزون (OUT)
                StockMovement::create([
                    'store_id'       => $dto->storeId,
                    'product_id'     => $variant->product_id,
                    'variant_id'     => $variant->id,
                    'type'           => StockMovementType::OUT,
                    'quantity'       => $material['quantity'],
                    'reference_type' => 'manufacturing_order',
                    'reference_id'   => $order->id,
                    'notes'          => "تصنيع (تعديل) - أمر رقم {$order->id}",
                    'created_by'     => $dto->updatedBy,
                ]);

                $affectedProductIds[] = (int) $variant->product_id;
            }

            // ── Step 7: إضافة المنتج النهائي للمخزون (IN) ────────
            StockMovement::create([
                'store_id'       => $dto->storeId,
                'product_id'     => $producedVariant->product_id,
                'variant_id'     => $producedVariant->id,
                'type'           => StockMovementType::IN,
                'quantity'       => $dto->producedQuantity,
                'reference_type' => 'manufacturing_order',
                'reference_id'   => $order->id,
                'notes'          => "إنتاج (تعديل) - أمر تصنيع رقم {$order->id}",
                'created_by'     => $dto->updatedBy,
            ]);

            // ── Step 8: تسجيل المصاريف الإضافية كخروج نقدي ──────
            if ($dto->additionalCosts > 0) {
                CashTransaction::create([
                    'store_id'         => $dto->storeId,
                    'type'             => CashTransactionType::OUT,
                    'amount'           => $dto->additionalCosts,
                    'reference_type'   => 'manufacturing_order',
                    'reference_id'     => $order->id,
                    'description'      => $dto->additionalCostsNotes
                        ? "مصاريف تصنيع (تعديل) - {$dto->additionalCostsNotes} - أمر رقم {$order->id}"
                        : "مصاريف تصنيع (تعديل) - أمر رقم {$order->id}",
                    'transaction_date' => today(),
                    'created_by'       => $dto->updatedBy,
                ]);
            }

            // ── Step 9: تحديث purchase_price وsale_price ────────
            $variantUpdates = ['purchase_price' => $unitCost];
            if ($dto->salePrice !== null) {
                $variantUpdates['sale_price'] = $dto->salePrice;
            }
            $producedVariant->update($variantUpdates);

            // ── Invalidate cache ─────────────────────────────────
            $this->cacheService->invalidateStock(
                storeId: $dto->storeId,
                productIds: array_unique($affectedProductIds),
            );
            $this->cacheService->invalidateProductsDropdown($dto->storeId);
            $this->cacheService->invalidateCashBalance($dto->storeId);

            return $order->fresh('items');
        });
    }

    // ── Cancel ───────────────────────────────────────────────────

    public function cancel(int $storeId, int $orderId, int $cancelledBy, ?string $reason = null): ManufacturingOrder
    {
        return DB::transaction(function () use ($storeId, $orderId, $cancelledBy, $reason) {

            $order = ManufacturingOrder::where('store_id', $storeId)
                ->with('items')
                ->findOrFail($orderId);

            if ($order->isCancelled()) {
                throw ValidationException::withMessages([
                    'order' => 'أمر التصنيع ملغي مسبقاً.',
                ]);
            }

            $order->update([
                'status'        => 'cancelled',
                'cancel_reason' => $reason,
                'cancelled_by'  => $cancelledBy,
                'cancelled_at'  => now(),
            ]);

            $affectedProductIds = [(int) $order->produced_product_id];

            // عكس خصم المواد الخام (إعادتها للمخزون)
            foreach ($order->items as $item) {
                StockMovement::create([
                    'store_id'       => $storeId,
                    'product_id'     => $item->product_id,
                    'variant_id'     => $item->variant_id,
                    'type'           => StockMovementType::IN,
                    'quantity'       => $item->quantity,
                    'reference_type' => 'manufacturing_order_cancel',
                    'reference_id'   => $order->id,
                    'notes'          => "إلغاء أمر تصنيع رقم {$order->id}",
                    'created_by'     => $cancelledBy,
                ]);

                $affectedProductIds[] = (int) $item->product_id;
            }

            // عكس إضافة المنتج النهائي (خصمه من المخزون)
            StockMovement::create([
                'store_id'       => $storeId,
                'product_id'     => $order->produced_product_id,
                'variant_id'     => $order->produced_variant_id,
                'type'           => StockMovementType::OUT,
                'quantity'       => $order->produced_quantity,
                'reference_type' => 'manufacturing_order_cancel',
                'reference_id'   => $order->id,
                'notes'          => "إلغاء إنتاج - أمر تصنيع رقم {$order->id}",
                'created_by'     => $cancelledBy,
            ]);

            // عكس المصاريف الإضافية (استرداد نقدي)
            if ($order->additional_costs > 0) {
                CashTransaction::create([
                    'store_id'         => $storeId,
                    'type'             => CashTransactionType::IN,
                    'amount'           => $order->additional_costs,
                    'reference_type'   => 'manufacturing_order_cancel',
                    'reference_id'     => $order->id,
                    'description'      => "استرداد مصاريف تصنيع - إلغاء أمر رقم {$order->id}",
                    'transaction_date' => today(),
                    'created_by'       => $cancelledBy,
                ]);
                $this->cacheService->invalidateCashBalance($storeId);
            }

            // ── عكس تحديث الأسعار على الـ variant ────────────────
            $producedVariant = $order->producedVariant;
            if ($producedVariant) {
                $previousOrder = ManufacturingOrder::where('store_id', $storeId)
                    ->where('produced_variant_id', $order->produced_variant_id)
                    ->where('id', '!=', $order->id)
                    ->where('status', 'confirmed')
                    ->orderByDesc('id')
                    ->first();

                if ($previousOrder) {
                    $producedVariant->update([
                        'purchase_price' => $previousOrder->unit_cost,
                    ]);
                } else {
                    $producedVariant->update([
                        'purchase_price' => 0,
                    ]);
                }
            }

            $this->cacheService->invalidateStock(
                storeId: $storeId,
                productIds: array_unique($affectedProductIds),
            );
            $this->cacheService->invalidateProductsDropdown($storeId);

            return $order->fresh('items');
        });
    }

    // ── Delete ───────────────────────────────────────────────────

    public function delete(int $storeId, int $orderId): void
    {
        DB::transaction(function () use ($storeId, $orderId) {
            $order = ManufacturingOrder::where('store_id', $storeId)
                ->with('items')
                ->findOrFail($orderId);

            if (! $order->isCancelled()) {
                throw ValidationException::withMessages([
                    'order' => 'يجب إلغاء أمر التصنيع أولاً قبل حذفه.',
                ]);
            }

            $affectedProductIds = array_merge(
                [(int) $order->produced_product_id],
                $order->items->pluck('product_id')->map(fn($id) => (int) $id)->all()
            );

            // حذف حركات المخزون والنقدية
            StockMovement::whereIn('reference_type', ['manufacturing_order', 'manufacturing_order_cancel'])
                ->where('reference_id', $order->id)
                ->delete();

            CashTransaction::whereIn('reference_type', ['manufacturing_order', 'manufacturing_order_cancel'])
                ->where('reference_id', $order->id)
                ->delete();

            $order->items()->delete();
            $order->delete();

            $this->cacheService->invalidateStock(
                storeId: $storeId,
                productIds: array_unique($affectedProductIds),
            );
            $this->cacheService->invalidateProductsDropdown($storeId);
        });
    }

    // ── List ─────────────────────────────────────────────────────

    public function list(int $storeId, int $perPage = 10, array $filters = []): LengthAwarePaginator
    {
        return ManufacturingOrder::where('store_id', $storeId)
            ->when(isset($filters['status']), fn($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['search']), fn($q) => $q->where(function ($q) use ($filters) {
                $q->where('order_number', 'like', '%' . $filters['search'] . '%')
                  ->orWhere('produced_product_name', 'like', '%' . $filters['search'] . '%')
                  ->orWhere('produced_variant_name', 'like', '%' . $filters['search'] . '%');
            }))
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    // ── BOM ──────────────────────────────────────────────────────

    public function getBom(int $variantId, int $storeId): array
    {
        $bom = ProductBomItem::where('variant_id', $variantId)
            ->with(['rawVariant:id,name,purchase_price,product_id,units_per_pack', 'rawVariant.product:id,name'])
            ->get();

        return $bom->map(fn($item) => [
            'raw_variant_id'   => $item->raw_variant_id,
            'raw_product_name' => $item->rawVariant?->product?->name ?? $item->raw_product_name,
            'raw_variant_name' => $item->rawVariant?->name ?? $item->raw_variant_name,
            'quantity'         => $item->quantity,
            'unit_cost'        => $item->rawVariant?->purchase_price ?? 0,
            'current_stock'    => $item->rawVariant?->current_stock ?? 0,
            'units_per_pack'   => $item->rawVariant?->units_per_pack ?? null,
        ])->toArray();
    }

    /**
     * حفظ/تحديث وصفة الإنتاج
     */
    public function saveBom(int $variantId, int $storeId, array $items): void
    {
        DB::transaction(function () use ($variantId, $storeId, $items) {
            // حذف الوصفة القديمة
            ProductBomItem::where('variant_id', $variantId)->delete();

            foreach ($items as $item) {
                $rawVariant = ProductVariant::where('store_id', $storeId)
                    ->with('product:id,name')
                    ->findOrFail($item['raw_variant_id']);

                ProductBomItem::create([
                    'store_id'         => $storeId,
                    'variant_id'       => $variantId,
                    'raw_variant_id'   => $rawVariant->id,
                    'raw_product_name' => $rawVariant->product?->name ?? '',
                    'raw_variant_name' => $rawVariant->name,
                    'quantity'         => $item['quantity'],
                ]);
            }
        });
    }
}
