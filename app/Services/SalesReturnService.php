<?php

namespace App\Services;

use App\Domain\Store\DTOs\CreateSalesReturnDTO;
use App\Domain\Store\DTOs\UpdateSalesReturnDTO;
use App\Domain\Store\Enums\CashTransactionType;
use App\Domain\Store\Enums\PartyType;
use App\Domain\Store\Enums\StockMovementType;
use App\Domain\Store\Enums\TransactionType;
use App\Models\CashTransaction;
use App\Models\FinancialTransaction;
use App\Models\ProductVariant;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\StockMovement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesReturnService
{
    public function __construct(private CacheService $cacheService) {}

    public function create(CreateSalesReturnDTO $dto): SalesReturn
    {
        return DB::transaction(function () use ($dto) {
            if ($dto->salesInvoiceId) {
                SalesInvoice::where('store_id', $dto->storeId)
                    ->where('customer_id', $dto->customerId)
                    ->findOrFail($dto->salesInvoiceId);
            }

            $total = $this->calculateTotal($dto->items);
            $refund = (float) max($dto->refundAmount, 0);

            if ($refund > $total) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'المبلغ النقدي المرتجع لا يمكن أن يتجاوز إجمالي المرتجع.',
                ]);
            }

            $returnDate = !blank($dto->returnDate) ? $dto->returnDate : date('Y-m-d');

            $return = SalesReturn::create([
                'store_id' => $dto->storeId,
                'customer_id' => $dto->customerId,
                'sales_invoice_id' => $dto->salesInvoiceId,
                'return_number' => $dto->returnNumber,
                'return_date' => $returnDate,
                'total_amount' => $total,
                'refund_amount' => $refund,
                'remaining_amount' => round($total - $refund, 2),
                'notes' => $dto->notes,
                'created_by' => $dto->createdBy,
            ]);

            $affectedProductIds = [];
            foreach ($dto->items as $item) {
                $variant = ProductVariant::where('store_id', $dto->storeId)
                    ->with(['product' => fn($query) => $query
                        ->withoutGlobalScopes()
                        ->withTrashed()
                        ->select(['id', 'name'])])
                    ->findOrFail($item->variantId);

                $affectedProductIds[] = (int) $variant->product_id;

                SalesReturnItem::create([
                    'sales_return_id' => $return->id,
                    'variant_id' => $variant->id,
                    'product_name' => $variant->product?->name ?? 'منتج محذوف',
                    'variant_name' => $variant->name,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unitPrice,
                    'total_amount' => round($item->quantity * $item->unitPrice, 2),
                ]);

                StockMovement::create([
                    'store_id' => $dto->storeId,
                    'product_id' => $variant->product_id,
                    'variant_id' => $variant->id,
                    'type' => StockMovementType::IN,
                    'quantity' => $item->quantity,
                    'reference_type' => 'sales_return',
                    'reference_id' => $return->id,
                    'notes' => "مرتجع بيع رقم {$return->return_number}",
                    'created_by' => $dto->createdBy,
                ]);
            }

            FinancialTransaction::create([
                'store_id' => $dto->storeId,
                'party_type' => PartyType::CUSTOMER,
                'party_id' => $dto->customerId,
                'type' => TransactionType::CREDIT,
                'amount' => $total,
                'reference_type' => 'sales_return',
                'reference_id' => $return->id,
                'description' => "مرتجع بيع رقم {$return->return_number}",
                'created_by' => $dto->createdBy,
            ]);

            if ($refund > 0) {
                CashTransaction::create([
                    'store_id' => $dto->storeId,
                    'type' => CashTransactionType::OUT,
                    'amount' => $refund,
                    'reference_type' => 'sales_return',
                    'reference_id' => $return->id,
                    'description' => "رد نقدية للعميل - مرتجع {$return->return_number}",
                    'transaction_date' => $returnDate,
                    'created_by' => $dto->createdBy,
                ]);

                FinancialTransaction::create([
                    'store_id' => $dto->storeId,
                    'party_type' => PartyType::CUSTOMER,
                    'party_id' => $dto->customerId,
                    'type' => TransactionType::DEBIT,
                    'amount' => $refund,
                    'reference_type' => 'sales_return_refund',
                    'reference_id' => $return->id,
                    'description' => "رد نقدية - مرتجع {$return->return_number}",
                    'created_by' => $dto->createdBy,
                ]);
            }

            $this->cacheService->invalidateStock(
                storeId: $dto->storeId,
                productIds: $affectedProductIds,
            );
            $this->cacheService->invalidateProductsDropdown($dto->storeId);
            $this->cacheService->invalidateCustomerBalance($dto->customerId);
            if ($refund > 0) {
                $this->cacheService->invalidateCashBalance($dto->storeId);
            }

            return $return->load('items.variant.product.category', 'customer', 'invoice', 'createdBy');
        });
    }

    public function list(int $storeId, array $filters = []): Collection
    {
        $query = SalesReturn::query()
            ->with(['customer:id,name,phone', 'invoice:id,invoice_number'])
            ->withCount('items')
            ->where('store_id', $storeId);

        if (! empty($filters['search'])) {
            $search = '%' . $filters['search'] . '%';
            $query->whereHas('invoice', function ($invoiceQuery) use ($search) {
                $invoiceQuery->where('invoice_number', 'like', $search);
            });
        }

        if (! empty($filters['customer_id'])) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }

        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from'] . ' 00:00:00');
        }

        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', $filters['to'] . ' 23:59:59');
        }

        return $query
            ->orderByDesc('created_at')
            ->get()
            ->map(fn(SalesReturn $r) => [
                'id' => $r->id,
                'return_number' => $r->return_number,
                'customer_name' => $r->customer?->name,
                'invoice_number' => $r->invoice?->invoice_number ?? '—',
                'total_amount' => $r->total_amount,
                'refund_amount' => $r->refund_amount,
                'remaining_amount' => $r->remaining_amount,
                'items_count' => $r->items_count,
                'date' => optional($r->return_date ?? $r->created_at)->format('Y-m-d'),
                'return_date' => optional($r->return_date ?? $r->created_at)->format('Y-m-d'),
            ]);
    }

    public function update(UpdateSalesReturnDTO $dto): SalesReturn
    {
        return DB::transaction(function () use ($dto) {
            $return = SalesReturn::with('items')
                ->where('store_id', $dto->storeId)
                ->findOrFail($dto->returnId);

            $oldCustomerId = $return->customer_id;
            $oldProductIds = [];
            foreach ($return->items as $item) {
                $variant = ProductVariant::withoutGlobalScopes()->find($item->variant_id);
                if ($variant) {
                    $oldProductIds[] = (int) $variant->product_id;
                }
            }

            // Delete old associated records
            $return->items()->delete();
            StockMovement::where('reference_type', 'sales_return')
                ->where('reference_id', $return->id)
                ->delete();
            FinancialTransaction::whereIn('reference_type', ['sales_return', 'sales_return_refund'])
                ->where('reference_id', $return->id)
                ->delete();
            CashTransaction::where('reference_type', 'sales_return')
                ->where('reference_id', $return->id)
                ->delete();

            // Calculate new totals
            $total = $this->calculateTotal($dto->items);
            $refund = (float) max($dto->refundAmount, 0);

            if ($refund > $total) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'المبلغ النقدي المرتجع لا يمكن أن يتجاوز إجمالي المرتجع.',
                ]);
            }

            // Update SalesReturn record
            $return->update([
                'customer_id' => $dto->customerId,
                'sales_invoice_id' => $dto->salesInvoiceId,
                'return_number' => $dto->returnNumber,
                'return_date' => $dto->returnDate,
                'total_amount' => $total,
                'refund_amount' => $refund,
                'remaining_amount' => round($total - $refund, 2),
                'notes' => $dto->notes,
            ]);

            $affectedProductIds = $oldProductIds;
            foreach ($dto->items as $item) {
                $variant = ProductVariant::where('store_id', $dto->storeId)
                    ->with(['product' => fn($query) => $query
                        ->withoutGlobalScopes()
                        ->withTrashed()
                        ->select(['id', 'name'])])
                    ->findOrFail($item->variantId);

                $affectedProductIds[] = (int) $variant->product_id;

                SalesReturnItem::create([
                    'sales_return_id' => $return->id,
                    'variant_id' => $variant->id,
                    'product_name' => $variant->product?->name ?? 'منتج محذوف',
                    'variant_name' => $variant->name,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unitPrice,
                    'total_amount' => round($item->quantity * $item->unitPrice, 2),
                ]);

                StockMovement::create([
                    'store_id' => $dto->storeId,
                    'product_id' => $variant->product_id,
                    'variant_id' => $variant->id,
                    'type' => StockMovementType::IN,
                    'quantity' => $item->quantity,
                    'reference_type' => 'sales_return',
                    'reference_id' => $return->id,
                    'notes' => "مرتجع بيع رقم {$return->return_number}",
                    'created_by' => $return->created_by,
                ]);
            }

            FinancialTransaction::create([
                'store_id' => $dto->storeId,
                'party_type' => PartyType::CUSTOMER,
                'party_id' => $dto->customerId,
                'type' => TransactionType::CREDIT,
                'amount' => $total,
                'reference_type' => 'sales_return',
                'reference_id' => $return->id,
                'description' => "مرتجع بيع رقم {$return->return_number}",
                'created_by' => $return->created_by,
            ]);

            if ($refund > 0) {
                CashTransaction::create([
                    'store_id' => $dto->storeId,
                    'type' => CashTransactionType::OUT,
                    'amount' => $refund,
                    'reference_type' => 'sales_return',
                    'reference_id' => $return->id,
                    'description' => "رد نقدية للعميل - مرتجع {$return->return_number}",
                    'transaction_date' => $dto->returnDate,
                    'created_by' => $return->created_by,
                ]);

                FinancialTransaction::create([
                    'store_id' => $dto->storeId,
                    'party_type' => PartyType::CUSTOMER,
                    'party_id' => $dto->customerId,
                    'type' => TransactionType::DEBIT,
                    'amount' => $refund,
                    'reference_type' => 'sales_return_refund',
                    'reference_id' => $return->id,
                    'description' => "رد نقدية - مرتجع {$return->return_number}",
                    'created_by' => $return->created_by,
                ]);
            }

            $this->cacheService->invalidateStock(
                storeId: $dto->storeId,
                productIds: array_unique($affectedProductIds),
            );
            $this->cacheService->invalidateProductsDropdown($dto->storeId);
            $this->cacheService->invalidateCustomerBalance($dto->customerId);
            if ($oldCustomerId != $dto->customerId) {
                $this->cacheService->invalidateCustomerBalance($oldCustomerId);
            }
            $this->cacheService->invalidateCashBalance($dto->storeId);

            return $return->load('items.variant.product.category', 'customer', 'invoice', 'createdBy');
        });
    }

    public function delete(int $storeId, int $returnId): SalesReturn
    {
        return DB::transaction(function () use ($storeId, $returnId) {
            $return = SalesReturn::with('items')
                ->where('store_id', $storeId)
                ->findOrFail($returnId);

            $customerId = $return->customer_id;
            $affectedProductIds = [];
            foreach ($return->items as $item) {
                $variant = ProductVariant::withoutGlobalScopes()->find($item->variant_id);
                if ($variant) {
                    $affectedProductIds[] = (int) $variant->product_id;
                }
            }

            StockMovement::where('reference_type', 'sales_return')
                ->where('reference_id', $return->id)
                ->delete();

            FinancialTransaction::whereIn('reference_type', ['sales_return', 'sales_return_refund'])
                ->where('reference_id', $return->id)
                ->delete();

            CashTransaction::where('reference_type', 'sales_return')
                ->where('reference_id', $return->id)
                ->delete();

            $return->items()->delete();
            $return->delete();

            $this->cacheService->invalidateStock($storeId, array_unique($affectedProductIds));
            $this->cacheService->invalidateProductsDropdown($storeId);
            $this->cacheService->invalidateCustomerBalance($customerId);
            $this->cacheService->invalidateCashBalance($storeId);

            return $return;
        });
    }

    private function calculateTotal(array $items): float
    {
        return round(array_sum(
            array_map(fn($item) => $item->quantity * $item->unitPrice, $items)
        ), 2);
    }
}
