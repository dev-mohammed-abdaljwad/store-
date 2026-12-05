<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Cash\ListCashTransactionsRequest;
use App\Http\Requests\Api\V1\Cash\OpeningBalanceRequest;
use App\Http\Requests\Api\V1\Cash\StoreCashTransactionRequest;
use App\Services\CashService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CashController extends Controller
{
    public function __construct(private CashService $cashService) {}

    public function openingBalance(OpeningBalanceRequest $request): JsonResponse
    {
        $this->cashService->setOpeningBalance(
            storeId: Auth::user()->getStoreId(),
            amount: $request->amount,
            createdBy: Auth::id(),
        );

        return response()->json(['message' => 'تم تسجيل الرصيد الافتتاحي.']);
    }

    public function dailyReport(Request $request): JsonResponse
    {
        $date   = $request->date ?? today()->toDateString();
        $perPage = $this->resolvePerPage($request, 20);
        $withTotal = $request->boolean('with_total', false);
        $fast = $request->has('fast')
            ? $request->boolean('fast')
            : ! $withTotal;

        $report = $this->cashService->getDailyReport(
            Auth::user()->getStoreId(),
            $date,
            $perPage,
            $fast,
        );

        return response()->json($report);
    }

    public function currentBalance(): JsonResponse
    {
        return response()->json([
            'balance' => $this->cashService->getCurrentBalance(
                Auth::user()->getStoreId()
            ),
        ]);
    }

    public function indexTransactions(ListCashTransactionsRequest $request): JsonResponse
    {
        $perPage = $this->resolvePerPage($request, 25);

        $result = $this->cashService->getTransactions(
            storeId: Auth::user()->getStoreId(),
            type: $request->validated('type'),
            search: $request->validated('search'),
            fromDate: $request->validated('from_date'),
            toDate: $request->validated('to_date'),
            perPage: $perPage,
        );

        return response()->json($result);
    }

    public function storeTransaction(StoreCashTransactionRequest $request): JsonResponse
    {
        $transaction = $this->cashService->recordManualTransaction(
            storeId: Auth::user()->getStoreId(),
            type: $request->type,
            amount: (float) $request->amount,
            description: $request->description,
            createdBy: Auth::id(),
            transactionDate: $request->transaction_date,
        );

        return response()->json([
            'message' => $request->type === 'out'
                ? 'تم تسجيل المصروف/السحب النقدي بنجاح.'
                : 'تم تسجيل الإيداع النقدي بنجاح.',
            'data' => $transaction,
        ], 201);
    }

    public function destroyTransaction(int $id): JsonResponse
    {
        $this->cashService->deleteManualTransaction(
            storeId: Auth::user()->getStoreId(),
            transactionId: $id,
        );

        return response()->json(['message' => 'تم حذف الحركة النقدية بنجاح.']);
    }
}
