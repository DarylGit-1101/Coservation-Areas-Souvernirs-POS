<?php

namespace Tests\Feature;

use App\Enums\DeviceType;
use App\Enums\ShiftStatus;
use App\Enums\StockMovementReason;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Panel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_runs_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('shop_settings', 1);
        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('devices', 1);
        $this->assertDatabaseCount('categories', 4);
        $this->assertDatabaseCount('products', 4);
        $this->assertDatabaseCount('product_variants', 5);
        $this->assertDatabaseCount('stock_movements', 5);
    }

    public function test_stock_on_hand_is_derived_from_append_only_deltas(): void
    {
        $this->seed(DatabaseSeeder::class);

        $variant = ProductVariant::query()->where('sku', 'MAG-HB-01')->firstOrFail();
        $this->assertSame(60, $variant->stockOnHand());

        StockMovement::query()->create([
            'product_variant_id' => $variant->id,
            'quantity_delta' => -3,
            'reason' => StockMovementReason::Sale,
            'occurred_at' => now(),
        ]);

        StockMovement::query()->create([
            'product_variant_id' => $variant->id,
            'quantity_delta' => 1,
            'reason' => StockMovementReason::RefundRestock,
            'occurred_at' => now(),
        ]);

        $this->assertSame(58, $variant->stockOnHand());
    }

    public function test_soft_deleted_sku_can_be_reused_via_partial_unique_index(): void
    {
        $product = Product::query()->create(['name' => 'Test Souvenir']);

        $first = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => 'Default',
            'sku' => 'TEST-SKU-1',
            'barcode' => '1234567890123',
            'price_cents' => 1500,
        ]);

        $first->delete();

        $replacement = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => 'Default',
            'sku' => 'TEST-SKU-1',
            'barcode' => '1234567890123',
            'price_cents' => 1800,
        ]);

        $this->assertNotEquals($first->id, $replacement->id);
    }

    public function test_device_cannot_have_two_open_shifts_simultaneously(): void
    {
        $user = User::factory()->create(['role' => UserRole::Cashier]);
        $device = Device::query()->create([
            'code' => 'REG9',
            'name' => 'Test Register',
            'type' => DeviceType::Register,
        ]);

        Shift::query()->create([
            'device_id' => $device->id,
            'opened_by_user_id' => $user->id,
            'status' => ShiftStatus::Open,
            'opening_float_cents' => 20000,
            'opened_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        Shift::query()->create([
            'device_id' => $device->id,
            'opened_by_user_id' => $user->id,
            'status' => ShiftStatus::Open,
            'opening_float_cents' => 20000,
            'opened_at' => now(),
        ]);
    }

    public function test_filament_panel_access_enforces_active_admin_or_supervisor_role(): void
    {
        $panel = new Panel;

        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $supervisor = User::factory()->create(['role' => UserRole::Supervisor, 'is_active' => true]);
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'is_active' => true]);
        $inactiveAdmin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => false]);

        $this->assertTrue($admin->canAccessPanel($panel));
        $this->assertTrue($supervisor->canAccessPanel($panel));
        $this->assertFalse($cashier->canAccessPanel($panel));
        $this->assertFalse($inactiveAdmin->canAccessPanel($panel));
    }

    public function test_audit_logs_and_stock_movements_are_immutable_at_model_and_db_layers(): void
    {
        $this->seed(DatabaseSeeder::class);

        $audit = AuditLog::query()->create([
            'id' => (string) Str::uuid(),
            'event_type' => 'test_event',
            'payload' => ['ok' => true],
            'occurred_at' => now(),
        ]);

        $movement = StockMovement::query()->firstOrFail();

        // Eloquent model guards block updates and deletes
        $this->assertThrows(fn () => $audit->update(['event_type' => 'tampered']), LogicException::class);
        $this->assertThrows(fn () => $audit->delete(), LogicException::class);
        $this->assertThrows(fn () => $movement->update(['quantity_delta' => 999]), LogicException::class);
        $this->assertThrows(fn () => $movement->delete(), LogicException::class);

        // Database-level triggers block raw query builder updates and deletes
        $this->assertThrows(
            fn () => DB::table('audit_logs')->where('id', $audit->id)->update(['event_type' => 'tampered']),
            QueryException::class,
        );
        $this->assertThrows(
            fn () => DB::table('audit_logs')->where('id', $audit->id)->delete(),
            QueryException::class,
        );
        $this->assertThrows(
            fn () => DB::table('stock_movements')->where('id', $movement->id)->update(['quantity_delta' => 999]),
            QueryException::class,
        );
        $this->assertThrows(
            fn () => DB::table('stock_movements')->where('id', $movement->id)->delete(),
            QueryException::class,
        );
    }
}
