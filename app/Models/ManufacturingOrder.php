<?php

namespace App\Models;

use App\Models\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManufacturingOrder extends Model
{
    use BelongsToStore;

    protected $fillable = [
        'store_id',
        'order_number',
        'order_date',
        'notes',
        'status',
        'produced_product_id',
        'produced_variant_id',
        'produced_product_name',
        'produced_variant_name',
        'produced_quantity',
        'materials_cost',
        'additional_costs',
        'additional_costs_notes',
        'production_cost',
        'unit_cost',
        'sale_price',
        'cancel_reason',
        'cancelled_by',
        'cancelled_at',
        'created_by',
    ];

    protected $casts = [
        'order_date'        => 'date',
        'produced_quantity'  => 'float',
        'materials_cost'    => 'float',
        'additional_costs'  => 'float',
        'production_cost'   => 'float',
        'unit_cost'         => 'float',
        'sale_price'        => 'float',
        'cancelled_at'      => 'datetime',
    ];

    // ── Relationships ────────────────────────────────────────────

    public function items(): HasMany
    {
        return $this->hasMany(ManufacturingOrderItem::class, 'order_id');
    }

    public function producedVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'produced_variant_id');
    }

    public function producedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'produced_product_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    // ── Helpers ──────────────────────────────────────────────────

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }
}
