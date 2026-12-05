<?php
namespace App\Services;

use App\Domain\Store\Enums\CashTransactionType;
use App\Models\CashTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashService
{
    public function __construct(private CacheService $cacheService) {}

    
    public function setOpeningBalance(int $storeId, float $amount, int $createdBy): void
    {
        $exists = CashTransaction::where('store_id', $storeId)
                                 ->where('type', CashTransactionType::OPENING_BALANCE)
                                 ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'opening_balance' => 'تم تسجيل الرصيد الافتتاحي مسبقاً.',
            ]);
        }

        CashTransaction::create([
            'store_id'         => $storeId,
            'type'             => CashTransactionType::OPENING_BALANCE,
            'amount'           => $amount,
            'description'      => 'الرصيد الافتتاحي',
            'transaction_date' => today(),
            'created_by'       => $createdBy,
        ]);

        $this->cacheService->invalidateCashBalance($storeId);
    }
    public function getDailyReport(int $storeId, string $date, int $perPage = 20, bool $fast = true): array
    {
        $totals = DB::table('cash_transactions')
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'in' THEN amount ELSE 0 END), 0) as total_in")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'out' THEN amount ELSE 0 END), 0) as total_out")
            ->where('store_id', $storeId)
            ->where('transaction_date', $date)
            ->first();

        $totalIn = (float) ($totals->total_in ?? 0);
        $totalOut = (float) ($totals->total_out ?? 0);

        $transactionsQuery = DB::table('cash_transactions')
            ->select(['id', 'type', 'amount', 'description', 'reference_type', 'reference_id', 'transaction_date', 'created_at'])
            ->where('store_id', $storeId)
            ->where('transaction_date', $date)
            ->orderBy('created_at', 'desc');

        $transactions = ($fast
            ? $transactionsQuery->simplePaginate($perPage)
            : $transactionsQuery->paginate($perPage))
            ->through(fn($t) => [
                'id'             => $t->id,
                'raw_type'       => $t->type,
                'type'           => CashTransactionType::from($t->type)->label(),
                'amount'         => (float) $t->amount,
                'description'    => $t->description,
                'reference_type' => $t->reference_type,
                'reference_id'   => $t->reference_id,
                'transaction_date' => $t->transaction_date,
                'time'           => \Carbon\Carbon::parse($t->created_at)->format('H:i'),
            ])
            ->withQueryString();

        return [
            'date'            => $date,
            'total_in'        => $totalIn,
            'total_out'       => $totalOut,
            'net'             => $totalIn - $totalOut,
            'current_balance' => $this->cacheService->getCashBalance($storeId),
            'transactions'    => $transactions,
        ];
    }

    public function recordManualTransaction(
        int $storeId,
        string $type,
        float $amount,
        string $description,
        int $createdBy,
        ?string $transactionDate = null
    ): CashTransaction {
        $enumType = CashTransactionType::from($type);

        if ($enumType === CashTransactionType::OUT) {
            $currentBalance = $this->getCurrentBalance($storeId);
            if ($amount > $currentBalance) {
                throw ValidationException::withMessages([
                    'amount' => 'رصيد الخزنة الحالي (' . number_format($currentBalance, 2) . ') لا يكفي لإتمام عملية السحب / المصروفات.',
                ]);
            }
        }

        $refType = $enumType === CashTransactionType::OUT ? 'manual_expense' : 'manual_deposit';

        $transaction = CashTransaction::create([
            'store_id'         => $storeId,
            'type'             => $enumType,
            'amount'           => $amount,
            'description'      => $description,
            'reference_type'   => $refType,
            'transaction_date' => $transactionDate ?: today()->toDateString(),
            'created_by'       => $createdBy,
        ]);

        $this->cacheService->invalidateCashBalance($storeId);

        return $transaction;
    }

    public function deleteManualTransaction(int $storeId, int $transactionId): void
    {
        $transaction = CashTransaction::where('store_id', $storeId)
            ->where('id', $transactionId)
            ->firstOrFail();

        // السماح بحذف الحركات اليدوية للمصروفات والإيداعات النقدية فقط
        $allowedRefTypes = ['manual_expense', 'manual_deposit', 'manual_cash', 'cash_expense', 'cash_deposit'];
        if (!in_array($transaction->reference_type, $allowedRefTypes, true) && !is_null($transaction->reference_type)) {
            throw ValidationException::withMessages([
                'transaction' => 'لا يمكن حذف حركات الخزنة المرتبطة بفواتير بيع أو شراء أو سداد عملاء/موردين من هنا.',
            ]);
        }

        $transaction->delete();

        $this->cacheService->invalidateCashBalance($storeId);
    }

    public function getTransactions(
        int $storeId,
        ?string $type = null,
        ?string $search = null,
        ?string $fromDate = null,
        ?string $toDate = null,
        int $perPage = 25
    ): array {
        $baseQuery = DB::table('cash_transactions')
            ->where('store_id', $storeId)
            ->when(
                $type !== null && $type !== '',
                fn ($q) => $q->where('type', $type),
                fn ($q) => $q->whereIn('type', [CashTransactionType::IN->value, CashTransactionType::OUT->value])
            )
            ->when(
                $search !== null && $search !== '',
                fn ($q) => $q->where('description', 'like', '%' . $search . '%')
            )
            ->when(
                $fromDate !== null && $fromDate !== '',
                fn ($q) => $q->whereDate('transaction_date', '>=', $fromDate)
            )
            ->when(
                $toDate !== null && $toDate !== '',
                fn ($q) => $q->whereDate('transaction_date', '<=', $toDate)
            );

        $totals = (clone $baseQuery)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'in' THEN amount ELSE 0 END), 0) as total_in")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'out' THEN amount ELSE 0 END), 0) as total_out")
            ->first();

        $totalIn = round((float) ($totals->total_in ?? 0), 2);
        $totalOut = round((float) ($totals->total_out ?? 0), 2);

        $transactions = (clone $baseQuery)
            ->select(['id', 'type', 'description', 'amount', 'transaction_date', 'reference_type'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->through(fn ($t) => [
                'id'               => (int) $t->id,
                'type'             => $t->type,
                'description'      => $t->description,
                'amount'           => (float) $t->amount,
                'transaction_date' => $t->transaction_date,
                'reference_type'   => $t->reference_type,
            ])
            ->withQueryString();

        return [
            'data'      => $transactions,
            'total_in'  => $totalIn,
            'total_out' => $totalOut,
            'net'       => round($totalIn - $totalOut, 2),
        ];
    }

    public function getCurrentBalance(int $storeId): float
    {
        return $this->cacheService->getCashBalance($storeId);
    }
}