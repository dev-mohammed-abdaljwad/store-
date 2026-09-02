<?php

namespace App\Models;

use App\Models\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductBomItem extends Model
{
    use BelongsToStore;

    protected $table = 'product_bom_items';

    protected $fillable = [
        'store_id',
        'variant_id',
        'raw_variant_id',
        'raw_product_name',
        'raw_variant_name',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'float',
    ];

    // ── Relationships ────────────────────────────────────────────

    /** المنتج النهائي (الـ variant المصنَّع) */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /** المادة الخام */
    public function rawVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'raw_variant_id');
    }
}
