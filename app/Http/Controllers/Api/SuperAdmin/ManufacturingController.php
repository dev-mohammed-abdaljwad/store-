<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Domain\Store\DTOs\CreateManufacturingOrderDTO;
use App\Domain\Store\DTOs\UpdateManufacturingOrderDTO;
use App\Domain\Store\DTOs\ManufacturingItemDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Manufacturing\StoreManufacturingOrderRequest;
use App\Http\Requests\Api\V1\Manufacturing\UpdateManufacturingOrderRequest;
use App\Models\ProductVariant;
use App\Services\ManufacturingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ManufacturingController extends Controller
{
    public function __construct(private ManufacturingService $manufacturingService) {}

    // ── قائمة أوامر التصنيع ──────────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        $storeId = Auth::user()->getStoreId();
        $perPage = min((int) $request->input('per_page', 10), 50);

        $filters = array_filter([
            'status' => $request->input('status'),
            'search' => $request->input('search'),
        ]);

        $orders = $this->manufacturingService->list($storeId, $perPage, $filters);

        return response()->json($orders);
    }

    // ── تفاصيل أمر تصنيع ─────────────────────────────────────────

    public function show(int $id): JsonResponse
    {
        $storeId = Auth::user()->getStoreId();

        $order = \App\Models\ManufacturingOrder::where('store_id', $storeId)
            ->with('items')
            ->findOrFail($id);

        return response()->json(['order' => $order]);
    }

    // ── إنشاء أمر تصنيع ──────────────────────────────────────────

    public function store(StoreManufacturingOrderRequest $request): JsonResponse
    {
        $storeId = Auth::user()->getStoreId();
        $data    = $request->validated();

        $items = array_map(
            fn($item) => new ManufacturingItemDTO(
                variantId: $item['variant_id'],
                quantity:  (float) $item['quantity'],
                unitCost:  (float) $item['unit_cost'],
            ),
            $data['items']
        );

        $dto = new CreateManufacturingOrderDTO(
            storeId:              $storeId,
            createdBy:            Auth::id(),
            producedVariantId:    $data['produced_variant_id'],
            producedQuantity:     (float) $data['produced_quantity'],
            orderDate:            $data['order_date'],
            orderNumber:          $data['order_number'] ?? null,
            notes:                $data['notes'] ?? null,
            additionalCosts:      (float) ($data['additional_costs'] ?? 0),
            additionalCostsNotes: $data['additional_costs_notes'] ?? null,
            salePrice:            isset($data['sale_price']) ? (float) $data['sale_price'] : null,
            items:                $items,
        );

        $order = $this->manufacturingService->create($dto);

        return response()->json([
            'message' => 'تم إنشاء أمر التصنيع بنجاح.',
            'order'   => $order->load('items'),
        ], 201);
    }

    // ── تعديل أمر تصنيع ──────────────────────────────────────────

    public function update(UpdateManufacturingOrderRequest $request, int $id): JsonResponse
    {
        $storeId = Auth::user()->getStoreId();
        $data    = $request->validated();

        $items = array_map(
            fn($item) => new ManufacturingItemDTO(
                variantId: $item['variant_id'],
                quantity:  (float) $item['quantity'],
                unitCost:  (float) $item['unit_cost'],
            ),
            $data['items']
        );

        $dto = new UpdateManufacturingOrderDTO(
            orderId:              $id,
            storeId:              $storeId,
            updatedBy:            Auth::id(),
            producedVariantId:    $data['produced_variant_id'],
            producedQuantity:     (float) $data['produced_quantity'],
            orderDate:            $data['order_date'],
            orderNumber:          $data['order_number'] ?? null,
            notes:                $data['notes'] ?? null,
            additionalCosts:      (float) ($data['additional_costs'] ?? 0),
            additionalCostsNotes: $data['additional_costs_notes'] ?? null,
            salePrice:            isset($data['sale_price']) ? (float) $data['sale_price'] : null,
            items:                $items,
        );

        $order = $this->manufacturingService->update($dto);

        return response()->json([
            'message' => 'تم تعديل أمر التصنيع بنجاح.',
            'order'   => $order->load('items'),
        ]);
    }

    // ── إلغاء أمر تصنيع ──────────────────────────────────────────

    public function cancel(Request $request, int $id): JsonResponse
    {
        $storeId = Auth::user()->getStoreId();

        $order = $this->manufacturingService->cancel(
            storeId:     $storeId,
            orderId:     $id,
            cancelledBy: Auth::id(),
            reason:      $request->input('reason'),
        );

        return response()->json([
            'message' => 'تم إلغاء أمر التصنيع.',
            'order'   => $order,
        ]);
    }

    // ── حذف أمر تصنيع (مُلغى فقط) ────────────────────────────────

    public function destroy(int $id): JsonResponse
    {
        $storeId = Auth::user()->getStoreId();
        $this->manufacturingService->delete($storeId, $id);

        return response()->json(['message' => 'تم حذف أمر التصنيع.']);
    }

    // ── BOM — جلب الوصفة ─────────────────────────────────────────

    public function getBom(int $variantId): JsonResponse
    {
        $storeId = Auth::user()->getStoreId();

        // تحقق أن الـ variant ينتمي للمتجر
        ProductVariant::where('store_id', $storeId)->findOrFail($variantId);

        $bom = $this->manufacturingService->getBom($variantId, $storeId);

        return response()->json(['bom' => $bom]);
    }

    // ── BOM — حفظ الوصفة ─────────────────────────────────────────

    public function saveBom(Request $request, int $variantId): JsonResponse
    {
        $request->validate([
            'items'                  => ['required', 'array'],
            'items.*.raw_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity'       => ['required', 'numeric', 'min:0.001'],
        ]);

        $storeId = Auth::user()->getStoreId();

        // تحقق أن الـ variant ينتمي للمتجر
        ProductVariant::where('store_id', $storeId)->findOrFail($variantId);

        $this->manufacturingService->saveBom($variantId, $storeId, $request->input('items'));

        $bom = $this->manufacturingService->getBom($variantId, $storeId);

        return response()->json([
            'message' => 'تم حفظ وصفة الإنتاج.',
            'bom'     => $bom,
        ]);
    }
}
