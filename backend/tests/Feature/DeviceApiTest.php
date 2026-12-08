<?php

namespace Tests\Feature;

use App\Enums\DeviceType;
use App\Enums\ShiftStatus;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeviceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_only_admin_can_list_devices_while_supervisor_and_cashier_are_forbidden(): void
    {
        $admin = User::query()->where('staff_id', 'ADM01')->firstOrFail();
        $supervisor = User::query()->where('staff_id', 'SUP01')->firstOrFail();
        $cashier = User::query()->where('staff_id', 'CSH01')->firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/devices')
            ->assertOk()
            ->assertJsonPath('devices.0.code', 'REG1');

        $this->actingAs($supervisor, 'sanctum')
            ->getJson('/api/devices')
            ->assertForbidden();

        $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/devices')
            ->assertForbidden();
    }

    public function test_only_admin_can_create_device_and_writes_audit_log(): void
    {
        $admin = User::query()->where('staff_id', 'ADM01')->firstOrFail();
        $supervisor = User::query()->where('staff_id', 'SUP01')->firstOrFail();
        $cashier = User::query()->where('staff_id', 'CSH01')->firstOrFail();

        $this->actingAs($supervisor, 'sanctum')
            ->postJson('/api/devices', [
                'code' => 'reg2',
                'name' => 'Counter #2',
                'type' => DeviceType::Register->value,
            ])
            ->assertForbidden();

        $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/devices', [
                'code' => 'reg2',
                'name' => 'Counter #2',
                'type' => DeviceType::Register->value,
            ])
            ->assertForbidden();

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/devices', [
                'code' => ' reg2 ',
                'name' => 'Counter #2',
                'type' => DeviceType::Register->value,
            ])
            ->assertCreated()
            ->assertJsonPath('device.code', 'REG2')
            ->assertJsonPath('device.name', 'Counter #2')
            ->assertJsonPath('device.type', 'register')
            ->assertJsonPath('device.active_shift', null);

        $deviceId = $response->json('device.id');

        $this->assertDatabaseHas('devices', [
            'id' => $deviceId,
            'code' => 'REG2',
            'name' => 'Counter #2',
            'type' => 'register',
            'is_active' => true,
        ]);

        $this->assertSame(
            1,
            AuditLog::query()
                ->where('event_type', 'device_created')
                ->where('auditable_id', $deviceId)
                ->count()
        );

        // Duplicate code must fail validation
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/devices', [
                'code' => 'REG2',
                'name' => 'Duplicate Counter',
                'type' => DeviceType::Register->value,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_cashier_can_check_active_shift_for_bound_device(): void
    {
        $supervisor = User::query()->where('staff_id', 'SUP01')->firstOrFail();
        $cashier = User::query()->where('staff_id', 'CSH01')->firstOrFail();
        $device = Device::query()->where('code', 'REG1')->firstOrFail();

        $this->actingAs($cashier, 'sanctum')
            ->getJson("/api/devices/{$device->id}/active-shift")
            ->assertOk()
            ->assertJsonPath('device.code', 'REG1')
            ->assertJsonPath('active_shift', null);

        $shift = Shift::query()->create([
            'id' => (string) Str::uuid(),
            'device_id' => $device->id,
            'opened_by_user_id' => $supervisor->id,
            'status' => ShiftStatus::Open,
            'opening_float_cents' => 20000,
            'opened_at' => now(),
        ]);

        $this->actingAs($cashier, 'sanctum')
            ->getJson("/api/devices/{$device->id}/active-shift")
            ->assertOk()
            ->assertJsonPath('active_shift.id', $shift->id)
            ->assertJsonPath('active_shift.opening_float_cents', 20000)
            ->assertJsonPath('active_shift.status', 'open');
    }
}
