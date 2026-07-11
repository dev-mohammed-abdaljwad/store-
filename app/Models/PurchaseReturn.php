<?php

namespace App\Models;

use App\Models\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturn extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id',
        'supplier_id',
        'purchase_invoice_id',
        'return_number',
        'return_date',
        'total_amount',
        'refund_amount',
        'remaining_amount',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'total_amount' => 'float',
        'refund_amount' => 'float',
        'remaining_amount' => 'float',
        'return_date' => 'date',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(\App\Models\PurchaseReturnItem::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function generateNumber(int $storeId): string
    {
        $year = now()->year;
        $last = static::withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->whereYear('created_at', $year)
            ->lockForUpdate()
            ->count();

        return sprintf('PR-%d-%04d', $year, $last + 1);
    }
}
