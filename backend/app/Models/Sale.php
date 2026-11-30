<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\SaleStatus;
use App\Enums\TaxMode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use HasUuids;

    protected $fillable = [
        'id',
        'receipt_number',
        'device_id',
        'shift_id',
        'cashier_id',
        'status',
        'currency_code',
        'tax_mode',
        'subtotal_cents',
        'discount_total_cents',
        'cart_discount_type',
        'cart_discount_value',
        'tax_total_cents',
        'donation_cents',
        'grand_total_cents',
        'paid_total_cents',
        'change_cents',
        'sync_discrepancy',
        'server_calculated_total_cents',
        'sold_at',
        'synced_at',
        'voided_at',
        'voided_by_user_id',
        'void_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => SaleStatus::class,
            'tax_mode' => TaxMode::class,
            'cart_discount_type' => DiscountType::class,
            'subtotal_cents' => 'integer',
            'discount_total_cents' => 'integer',
            'cart_discount_value' => 'integer',
            'tax_total_cents' => 'integer',
            'donation_cents' => 'integer',
            'grand_total_cents' => 'integer',
            'paid_total_cents' => 'integer',
            'change_cents' => 'integer',
            'sync_discrepancy' => 'boolean',
            'server_calculated_total_cents' => 'integer',
            'sold_at' => 'datetime',
            'synced_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /** @return BelongsTo<User, $this> */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_user_id');
    }

    /** @return HasMany<SaleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
