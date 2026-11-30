<?php

namespace App\Models;

use App\Enums\TaxMode;
use Illuminate\Database\Eloquent\Model;

class ShopSetting extends Model
{
    protected $fillable = [
        'shop_name',
        'currency_code',
        'tax_mode',
        'default_tax_rate_bps',
        'receipt_header',
        'receipt_footer',
    ];

    protected function casts(): array
    {
        return [
            'tax_mode' => TaxMode::class,
            'default_tax_rate_bps' => 'integer',
        ];
    }

    public static function current(): ?self
    {
        return static::query()->first();
    }
}
