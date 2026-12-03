<?php

namespace App\Http\Controllers\Api;

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementReason;
use App\Enums\TaxMode;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\ShopSetting;
use App\Models\StockMovement;
use App\Services\PricingCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaleSyncController extends Controller
{
    public function __construct(
        private readonly PricingCalculator $pricingCalculator,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'sales' => ['required', 'array', 'min:1', 'max:100'],
            'sales.*.id' => ['required', 'uuid'],
            'sales.*.receipt_number' => ['required', 'string', 'max:40'],
            'sales.*.device_id' => ['required', 'uuid', 'exists:devices,id'],
            'sales.*.shift_id' => ['required', 'uuid', 'exists:shifts,id'],
            'sales.*.cashier_id' => ['nullable', 'integer', 'exists:users,id'],
            'sales.*.status' => ['nullable', Rule::enum(SaleStatus::class)],
            'sales.*.currency_code' => ['required', 'string', 'size:3'],
            'sales.*.tax_mode' => ['required', Rule::enum(TaxMode::class)],
            'sales.*.subtotal_cents' => ['required', 'integer', 'min:0'],
            'sales.*.discount_total_cents' => ['required', 'integer', 'min:0'],
            'sales.*.cart_discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'sales.*.cart_discount_value' => ['nullable', 'integer', 'min:0'],
            'sales.*.tax_total_cents' => ['required', 'integer', 'min:0'],
            'sales.*.donation_cents' => ['nullable', 'integer', 'min:0'],
            'sales.*.grand_total_cents' => ['required', 'integer', 'min:0'],
            'sales.*.paid_total_cents' => ['required', 'integer', 'min:0'],
            'sales.*.change_cents' => ['nullable', 'integer', 'min:0'],
            'sales.*.sold_at' => ['required', 'date'],
            'sales.*.notes' => ['nullable', 'string', 'max:2000'],

            'sales.*.items' => ['required', 'array', 'min:1'],
            'sales.*.items.*.id' => ['required', 'uuid'],
            'sales.*.items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'sales.*.items.*.is_custom_item' => ['nullable', 'boolean'],
            'sales.*.items.*.product_name_snapshot' => ['required', 'string', 'max:150'],
            'sales.*.items.*.variant_name_snapshot' => ['nullable', 'string', 'max:100'],
            'sales.*.items.*.sku_snapshot' => ['nullable', 'string', 'max:64'],
            'sales.*.items.*.quantity' => ['required', 'integer', 'min:1'],
            'sales.*.items.*.unit_price_cents' => ['required', 'integer', 'min:0'],
            'sales.*.items.*.unit_cost_cents' => ['nullable', 'integer', 'min:0'],
            'sales.*.items.*.discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'sales.*.items.*.discount_value' => ['nullable', 'integer', 'min:0'],
            'sales.*.items.*.discount_cents' => ['required', 'integer', 'min:0'],
            'sales.*.items.*.tax_rate_bps' => ['required', 'integer', 'min:0'],
            'sales.*.items.*.tax_cents' => ['required', 'integer', 'min:0'],
            'sales.*.items.*.line_total_cents' => ['required', 'integer', 'min:0'],

            'sales.*.payments' => ['present', 'array'],
            'sales.*.payments.*.id' => ['required', 'uuid'],
            'sales.*.payments.*.method' => ['required', Rule::enum(PaymentMethod::class)],
            'sales.*.payments.*.amount_cents' => ['required', 'integer', 'min:1'],
            'sales.*.payments.*.tendered_cents' => ['nullable', 'integer', 'min:0'],
            'sales.*.payments.*.reference' => ['nullable', 'string', 'max:100'],
            'sales.*.payments.*.paid_at' => ['required', 'date'],
        ]);

        $validator->after(function ($validator) use ($request): void {
            $sales = $request->input('sales');
            if (! is_array($sales)) {
                return;
            }

            foreach ($sales as $index => $sale) {
                if (! is_array($sale)) {
                    continue;
                }

                $grandTotal = isset($sale['grand_total_cents']) && is_numeric($sale['grand_total_cents'])
                    ? (int) $sale['grand_total_cents']
                    : 0;
                $payments = $sale['payments'] ?? [];

                if ($grandTotal > 0 && (! is_array($payments) || $payments === [])) {
                    $validator->errors()->add(
                        "sales.{$index}.payments",
                        'At least one payment is required when grand_total_cents is greater than 0.'
                    );
                }
            }
        });

        $validated = $validator->validate();

        $authUserId = $request->user()->id;
        $defaultTaxRateBps = (int) (ShopSetting::current()?->default_tax_rate_bps ?? 0);
        $results = [];
        $syncedDeviceIds = [];

        foreach ($validated['sales'] as $saleData) {
            $result = DB::transaction(function () use ($saleData, $authUserId, $defaultTaxRateBps): array {
                // Idempotent retry: never duplicate sale or double-deduct stock
                $existing = Sale::query()->find($saleData['id']);
                if ($existing !== null) {
                    return [
                        'id' => $existing->id,
                        'receipt_number' => $existing->receipt_number,
                        'status' => 'duplicate',
                        'sync_discrepancy' => (bool) $existing->sync_discrepancy,
                    ];
                }

                // Server-side verification without mutating the offline receipt snapshot
                $serverCalc = $this->pricingCalculator->calculate([
                    'tax_mode' => $saleData['tax_mode'],
                    'default_tax_rate_bps' => $defaultTaxRateBps,
                    'items' => array_map(fn (array $item): array => [
                        'unit_price_cents' => (int) $item['unit_price_cents'],
                        'quantity' => (int) $item['quantity'],
                        'discount_type' => $item['discount_type'] ?? null,
                        'discount_value' => (int) ($item['discount_value'] ?? 0),
                        'tax_rate_bps' => (int) $item['tax_rate_bps'],
                    ], $saleData['items']),
                    'cart_discount_type' => $saleData['cart_discount_type'] ?? null,
                    'cart_discount_value' => (int) ($saleData['cart_discount_value'] ?? 0),
                    'donation_cents' => (int) ($saleData['donation_cents'] ?? 0),
                    'payments' => array_map(fn (array $payment): array => [
                        'method' => $payment['method'],
                        'amount_cents' => (int) $payment['amount_cents'],
                        'tendered_cents' => isset($payment['tendered_cents']) ? (int) $payment['tendered_cents'] : null,
                    ], $saleData['payments']),
                ]);

                $hasDiscrepancy = $serverCalc['grand_total_cents'] !== (int) $saleData['grand_total_cents']
                    || $serverCalc['subtotal_cents'] !== (int) $saleData['subtotal_cents']
                    || $serverCalc['discount_total_cents'] !== (int) $saleData['discount_total_cents']
                    || $serverCalc['tax_total_cents'] !== (int) $saleData['tax_total_cents'];

                $cashierId = (int) ($saleData['cashier_id'] ?? $authUserId);
                $saleStatus = isset($saleData['status'])
                    ? SaleStatus::from($saleData['status'])
                    : SaleStatus::Completed;

                $sale = Sale::query()->create([
                    'id' => $saleData['id'],
                    'receipt_number' => $saleData['receipt_number'],
                    'device_id' => $saleData['device_id'],
                    'shift_id' => $saleData['shift_id'] ?? null,
                    'cashier_id' => $cashierId,
                    'status' => $saleStatus,
                    'currency_code' => strtoupper($saleData['currency_code']),
                    'tax_mode' => $saleData['tax_mode'],
                    'subtotal_cents' => (int) $saleData['subtotal_cents'],
                    'discount_total_cents' => (int) $saleData['discount_total_cents'],
                    'cart_discount_type' => $saleData['cart_discount_type'] ?? null,
                    'cart_discount_value' => (int) ($saleData['cart_discount_value'] ?? 0),
                    'tax_total_cents' => (int) $saleData['tax_total_cents'],
                    'donation_cents' => (int) ($saleData['donation_cents'] ?? 0),
                    'grand_total_cents' => (int) $saleData['grand_total_cents'],
                    'paid_total_cents' => (int) $saleData['paid_total_cents'],
                    'change_cents' => (int) ($saleData['change_cents'] ?? 0),
                    'sync_discrepancy' => $hasDiscrepancy,
                    'server_calculated_total_cents' => $serverCalc['grand_total_cents'],
                    'sold_at' => $saleData['sold_at'],
                    'synced_at' => now(),
                    'notes' => $saleData['notes'] ?? null,
                ]);

                // Preload referenced variants with parent product for inventory tracking check
                $variantIds = collect($saleData['items'])
                    ->pluck('product_variant_id')
                    ->filter()
                    ->unique()
                    ->values();

                $variants = ProductVariant::query()
                    ->with('product')
                    ->whereIn('id', $variantIds)
                    ->get()
                    ->keyBy('id');

                foreach ($saleData['items'] as $itemData) {
                    $variantId = $itemData['product_variant_id'] ?? null;
                    $variant = $variantId !== null ? $variants->get($variantId) : null;

                    SaleItem::query()->create([
                        'id' => $itemData['id'],
                        'sale_id' => $sale->id,
                        'product_variant_id' => $variantId,
                        'is_custom_item' => (bool) ($itemData['is_custom_item'] ?? ($variantId === null)),
                        'product_name_snapshot' => $itemData['product_name_snapshot'],
                        'variant_name_snapshot' => $itemData['variant_name_snapshot'] ?? null,
                        'sku_snapshot' => $itemData['sku_snapshot'] ?? null,
                        'quantity' => (int) $itemData['quantity'],
                        'unit_price_cents' => (int) $itemData['unit_price_cents'],
                        'unit_cost_cents' => (int) ($itemData['unit_cost_cents'] ?? ($variant?->cost_cents ?? 0)),
                        'discount_type' => $itemData['discount_type'] ?? null,
                        'discount_value' => (int) ($itemData['discount_value'] ?? 0),
                        'discount_cents' => (int) $itemData['discount_cents'],
                        'tax_rate_bps' => (int) $itemData['tax_rate_bps'],
                        'tax_cents' => (int) $itemData['tax_cents'],
                        'line_total_cents' => (int) $itemData['line_total_cents'],
                    ]);

                    // Append-only inventory delta for tracked variants on completed sales
                    if ($saleStatus === SaleStatus::Completed && $variant !== null && ($variant->product?->track_inventory ?? false)) {
                        StockMovement::query()->create([
                            'id' => (string) Str::uuid(),
                            'product_variant_id' => $variant->id,
                            'quantity_delta' => -1 * (int) $itemData['quantity'],
                            'reason' => StockMovementReason::Sale,
                            'reference_type' => Sale::class,
                            'reference_id' => $sale->id,
                            'user_id' => $cashierId,
                            'occurred_at' => $saleData['sold_at'],
                        ]);
                    }
                }

                foreach ($saleData['payments'] as $paymentData) {
                    Payment::query()->create([
                        'id' => $paymentData['id'],
                        'sale_id' => $sale->id,
                        'method' => $paymentData['method'],
                        'amount_cents' => (int) $paymentData['amount_cents'],
                        'tendered_cents' => isset($paymentData['tendered_cents'])
                            ? (int) $paymentData['tendered_cents']
                            : null,
                        'reference' => $paymentData['reference'] ?? null,
                        'paid_at' => $paymentData['paid_at'],
                    ]);
                }

                if ($hasDiscrepancy) {
                    AuditLog::query()->create([
                        'id' => (string) Str::uuid(),
                        'event_type' => 'sync_discrepancy',
                        'actor_user_id' => $cashierId,
                        'device_id' => $sale->device_id,
                        'auditable_type' => Sale::class,
                        'auditable_id' => $sale->id,
                        'payload' => [
                            'receipt_number' => $sale->receipt_number,
                            'client_grand_total_cents' => (int) $sale->grand_total_cents,
                            'server_grand_total_cents' => $serverCalc['grand_total_cents'],
                            'client_subtotal_cents' => (int) $sale->subtotal_cents,
                            'server_subtotal_cents' => $serverCalc['subtotal_cents'],
                            'client_discount_total_cents' => (int) $sale->discount_total_cents,
                            'server_discount_total_cents' => $serverCalc['discount_total_cents'],
                            'client_tax_total_cents' => (int) $sale->tax_total_cents,
                            'server_tax_total_cents' => $serverCalc['tax_total_cents'],
                        ],
                        'occurred_at' => now(),
                    ]);
                }

                return [
                    'id' => $sale->id,
                    'receipt_number' => $sale->receipt_number,
                    'status' => 'created',
                    'sync_discrepancy' => $hasDiscrepancy,
                ];
            });

            $syncedDeviceIds[$saleData['device_id']] = true;
            $results[] = $result;
        }

        if ($syncedDeviceIds !== []) {
            Device::query()
                ->whereIn('id', array_keys($syncedDeviceIds))
                ->update([
                    'last_seen_at' => now(),
                    'last_synced_at' => now(),
                ]);
        }

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'results' => $results,
        ]);
    }
}
