<?php

namespace App\Models;

use App\Models\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToStore, SoftDeletes;

    protected $fillable = [
        'store_id',
        'category_id',
        'name',
        'product_type',
    ];

    protected $casts = [
        'product_type' => 'string',
    ];

    // أنواع المنتج
    public const TYPE_FINISHED  = 'finished_product';
    public const TYPE_RAW       = 'raw_material';
    public const TYPE_SUPPLY    = 'supply';

    public function isFinished(): bool  { return $this->product_type === self::TYPE_FINISHED; }
    public function isRawMaterial(): bool { return $this->product_type === self::TYPE_RAW; }
    public function isSupply(): bool    { return $this->product_type === self::TYPE_SUPPLY; }

    // ── Relationships ────────────────────────────────────────────

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->where('is_active', true);
    }

    public function allVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }
}
