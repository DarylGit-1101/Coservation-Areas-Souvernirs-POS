<?php

namespace Tests\Feature;

use App\Enums\SaleStatus;
use App\Enums\ShiftStatus;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyncApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_shift_sync_is_idempotent_and_calculates_expected_cash_on_close(): void
    {
        $supervisor = User::query()->where('staff_id', 'SUP01')->firstOrFail();
        $cashier = User::query()->where('staff_id', 'CSH01')->firstOrFail();
        $device = Device::query()->where('code', 'REG1')->firstOrFail();
        $variant = ProductVariant::query()->where('sku', 'MAG-HB-01')->firstOrFail();
        $shiftId = (string) Str::uuid();

        // 1. Open shift offline as supervisor and sync
        $openPayload = [
            'shifts' => [[
                'id' => $shiftId,
                'device_id' => $device->id,
                'status' => ShiftStatus::Open->value,
                'opening_float_cents' => 10000,
                'opened_at' => now()->subHours(2)->toIso8601String(),
            ]],
        ];

        $this->actingAs($supervisor, 'sanctum')
            ->postJson('/api/sync/shifts', $openPayload)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'created');

        // Retrying open shift is idempotent
        $this->actingAs($supervisor, 'sanctum')
            ->postJson('/api/sync/shifts', $openPayload)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate');

        // 2. Cashier syncs a cash sale of 2400 cents inside that shift
        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sync/sales', [
                'sales' => [$this->buildSalePayload($device->id, $shiftId, $variant, 2, 2400)],
            ])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'created');

        // 3. Supervisor closes shift with blind counted cash of 12500 (100 cents over expected 12400)
        $closePayload = [
            'shifts' => [[
                'id' => $shiftId,
                'device_id' => $device->id,
                'status' => ShiftStatus::Closed->value,
                'opening_float_cents' => 10000,
                'counted_cash_cents' => 12500,
                'opened_at' => now()->subHours(2)->toIso8601String(),
                'closed_at' => now()->toIso8601String(),
            ]],
        ];

        $this->actingAs($supervisor, 'sanctum')
            ->postJson('/api/sync/shifts', $closePayload)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'updated')
            ->assertJsonPath('results.0.shift.expected_cash_cents', 12400)
            ->assertJsonPath('results.0.shift.counted_cash_cents', 12500)
            ->assertJsonPath('results.0.shift.variance_cents', 100);

        // Retrying close does not mutate the closed shift
        $this->actingAs($supervisor, 'sanctum')
            ->postJson('/api/sync/shifts', $closePayload)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate');

        $this->assertSame(1, Shift::query()->count());
        $this->assertSame(1, AuditLog::query()->where('event_type', 'shift_opened')->where('auditable_id', $shiftId)->count());
        $this->assertSame(1, AuditLog::query()->where('event_type', 'shift_closed')->where('auditable_id', $shiftId)->count());
    }

    public function test_cashier_can_open_and_close_shift_with_audit_logs(): void
    {
        $cashier = User::query()->where('staff_id', 'CSH01')->firstOrFail();
        $device = Device::query()->where('code', 'REG1')->firstOrFail();
        $shiftId = (string) Str::uuid();

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sync/shifts', [
                'shifts' => [[
                    'id' => $shiftId,
                    'device_id' => $device->id,
                    'status' => ShiftStatus::Open->value,
                    'opening_float_cents' => 15000,
                    'opened_at' => now()->subHour()->toIso8601String(),
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'created');

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sync/shifts', [
                'shifts' => [[
                    'id' => $shiftId,
                    'device_id' => $device->id,
                    'status' => ShiftStatus::Closed->value,
                    'opening_float_cents' => 15000,
                    'counted_cash_cents' => 15000,
                    'opened_at' => now()->subHour()->toIso8601String(),
                    'closed_at' => now()->toIso8601String(),
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'updated')
            ->assertJsonPath('results.0.shift.expected_cash_cents', 15000)
            ->assertJsonPath('results.0.shift.variance_cents', 0);

        $this->assertSame(1, AuditLog::query()->where('event_type', 'shift_opened')->where('auditable_id', $shiftId)->count());
        $this->assertSame(1, AuditLog::query()->where('event_type', 'shift_closed')->where('auditable_id', $shiftId)->count());
    }

    public function test_sale_sync_is_idempotent_and_deducts_stock_once(): void
    {
        $cashier = User::query()->where('email', 'cashier@conservation-pos.local')->firstOrFail();
        $device = Device::query()->where('code', 'REG1')->firstOrFail();
        $variant = ProductVariant::query()->where('sku', 'MAG-HB-01')->firstOrFail();
        $shift = Shift::query()->create([
            'id' => (string) Str::uuid(),
            'device_id' => $device->id,
            'opened_by_user_id' => $cashier->id,
            'status' => ShiftStatus::Open,
            'opening_float_cents' => 10000,
            'opened_at' => now()->subHour(),
        ]);

        $initialStock = $variant->stockOnHand();
        $payload = ['sales' => [$this->buildSalePayload($device->id, $shift->id, $variant, 3, 3600)]];

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sync/sales', $payload)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'created')
            ->assertJsonPath('results.0.sync_discrepancy', false);

        // Retry exact same payload: must not duplicate sale or double-deduct stock
        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sync/sales', $payload)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate');

        $this->assertSame(1, Sale::query()->count());
        $this->assertSame($initialStock - 3, $variant->stockOnHand());
        $this->assertSame(1, StockMovement::query()->where('reference_type', Sale::class)->count());
    }

    public function test_sale_sync_preserves_client_total_and_logs_audit_on_discrepancy(): void
    {
        $cashier = User::query()->where('email', 'cashier@conservation-pos.local')->firstOrFail();
        $device = Device::query()->where('code', 'REG1')->firstOrFail();
        $variant = ProductVariant::query()->where('sku', 'MAG-HB-01')->firstOrFail();
        $shift = Shift::query()->create([
            'id' => (string) Str::uuid(),
            'device_id' => $device->id,
            'opened_by_user_id' => $cashier->id,
            'status' => ShiftStatus::Open,
            'opening_float_cents' => 10000,
            'opened_at' => now()->subHour(),
        ]);

        // Real total for 2 * 1200 = 2400, but offline client sent 2399
        $salePayload = $this->buildSalePayload($device->id, $shift->id, $variant, 2, 2399);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sync/sales', ['sales' => [$salePayload]])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'created')
            ->assertJsonPath('results.0.sync_discrepancy', true);

        $sale = Sale::query()->findOrFail($salePayload['id']);
        // Receipt total MUST NOT be mutated
        $this->assertSame(2399, $sale->grand_total_cents);
        $this->assertSame(2400, $sale->server_calculated_total_cents);
        $this->assertTrue($sale->sync_discrepancy);

        $this->assertDatabaseHas('audit_logs', [
            'event_type' => 'sync_discrepancy',
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);
        $this->assertSame(1, AuditLog::query()->where('event_type', 'sync_discrepancy')->count());
    }

    public function test_sale_sync_allows_zero_total_complimentary_sale_with_empty_payments_and_rejects_unpaid_positive_sale(): void
    {
        $cashier = User::query()->where('email', 'cashier@conservation-pos.local')->firstOrFail();
        $device = Device::query()->where('code', 'REG1')->firstOrFail();
        $variant = ProductVariant::query()->where('sku', 'MAG-HB-01')->firstOrFail();
        $shift = Shift::query()->create([
            'id' => (string) Str::uuid(),
            'device_id' => $device->id,
            'opened_by_user_id' => $cashier->id,
            'status' => ShiftStatus::Open,
            'opening_float_cents' => 10000,
            'opened_at' => now()->subHour(),
        ]);

        // 100% discounted sale: grand_total_cents = 0, payments = []
        $zeroSalePayload = [
            'id' => (string) Str::uuid(),
            'receipt_number' => 'REG1-COMP01',
            'device_id' => $device->id,
            'shift_id' => $shift->id,
            'status' => SaleStatus::Completed->value,
            'currency_code' => 'MYR',
            'tax_mode' => 'inclusive',
            'subtotal_cents' => 1200,
            'discount_total_cents' => 1200,
            'cart_discount_type' => 'percent',
            'cart_discount_value' => 10000,
            'tax_total_cents' => 0,
            'donation_cents' => 0,
            'grand_total_cents' => 0,
            'paid_total_cents' => 0,
            'change_cents' => 0,
            'sold_at' => now()->toIso8601String(),
            'items' => [[
                'id' => (string) Str::uuid(),
                'product_variant_id' => $variant->id,
                'is_custom_item' => false,
                'product_name_snapshot' => $variant->product->name,
                'variant_name_snapshot' => $variant->name,
                'sku_snapshot' => $variant->sku,
                'quantity' => 1,
                'unit_price_cents' => 1200,
                'unit_cost_cents' => 350,
                'discount_cents' => 1200,
                'tax_rate_bps' => 0,
                'tax_cents' => 0,
                'line_total_cents' => 0,
            ]],
            'payments' => [],
        ];

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sync/sales', ['sales' => [$zeroSalePayload]])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'created')
            ->assertJsonPath('results.0.sync_discrepancy', false);

        // Positive grand_total_cents with empty payments MUST be rejected (422)
        $unpaidPositivePayload = $this->buildSalePayload($device->id, $shift->id, $variant, 1, 1200);
        $unpaidPositivePayload['payments'] = [];

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sync/sales', ['sales' => [$unpaidPositivePayload]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sales.0.payments']);

        // Overlong receipt_number (> 40 chars) MUST fail validation (422) instead of hitting PGSQL truncation
        $overlongReceiptPayload = $this->buildSalePayload($device->id, $shift->id, $variant, 1, 1200);
        $overlongReceiptPayload['receipt_number'] = str_repeat('R', 41);

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/sync/sales', ['sales' => [$overlongReceiptPayload]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sales.0.receipt_number']);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSalePayload(
        string $deviceId,
        ?string $shiftId,
        ProductVariant $variant,
        int $qty,
        int $grandTotalCents,
    ): array {
        $subtotal = $variant->price_cents * $qty;

        return [
            'id' => (string) Str::uuid(),
            'receipt_number' => 'REG1-'.strtoupper(Str::random(6)),
            'device_id' => $deviceId,
            'shift_id' => $shiftId,
            'status' => SaleStatus::Completed->value,
            'currency_code' => 'MYR',
            'tax_mode' => 'inclusive',
            'subtotal_cents' => $subtotal,
            'discount_total_cents' => 0,
            'tax_total_cents' => 0,
            'donation_cents' => 0,
            'grand_total_cents' => $grandTotalCents,
            'paid_total_cents' => $grandTotalCents,
            'change_cents' => 0,
            'sold_at' => now()->toIso8601String(),
            'items' => [[
                'id' => (string) Str::uuid(),
                'product_variant_id' => $variant->id,
                'is_custom_item' => false,
                'product_name_snapshot' => $variant->product->name,
                'variant_name_snapshot' => $variant->name,
                'sku_snapshot' => $variant->sku,
                'quantity' => $qty,
                'unit_price_cents' => $variant->price_cents,
                'unit_cost_cents' => $variant->cost_cents,
                'discount_cents' => 0,
                'tax_rate_bps' => 0,
                'tax_cents' => 0,
                'line_total_cents' => $subtotal,
            ]],
            'payments' => [[
                'id' => (string) Str::uuid(),
                'method' => 'cash',
                'amount_cents' => $grandTotalCents,
                'tendered_cents' => $grandTotalCents,
                'paid_at' => now()->toIso8601String(),
            ]],
        ];
    }
}
