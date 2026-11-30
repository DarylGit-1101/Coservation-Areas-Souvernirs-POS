<?php

namespace App\Models;

use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'id',
        'sale_id',
        'product_variant_id',
        'is_custom_item',
        'product_name_snapshot',
        'variant_name_snapshot',
        'sku_snapshot',
        'quantity',
        'unit_price_cents',
        'unit_cost_cents',
        'discount_type',
        'discount_value',
        'discount_cents',
        'tax_rate_bps',
        'tax_cents',
        'line_total_cents',
    ];

    protected function casts(): array
    {
        return [
            'is_custom_item' => 'boolean',
            'quantity' => 'integer',
            'unit_price_cents' => 'integer',
            'unit_cost_cents' => 'integer',
            'discount_type' => DiscountType::class,
            'discount_value' => 'integer',
            'discount_cents' => 'integer',
            'tax_rate_bps' => 'integer',
            'tax_cents' => 'integer',
            'line_total_cents' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
