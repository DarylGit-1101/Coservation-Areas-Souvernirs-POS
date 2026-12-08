<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_user_can_login_with_staff_id_access_profile_and_logout(): void
    {
        $login = $this->postJson('/api/auth/login', [
            'staff_id' => 'csh01',
            'password' => User::DEFAULT_PASSWORD,
            'device_code' => 'reg1',
        ]);

        $login->assertOk()
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'staff_id', 'name', 'email', 'role'],
                'device' => ['id', 'code', 'name', 'type'],
            ])
            ->assertJsonPath('user.staff_id', 'CSH01')
            ->assertJsonPath('device.code', 'REG1');

        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('staff_id', 'CSH01');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_user_can_login_with_only_staff_id_and_password_without_device_code(): void
    {
        $login = $this->postJson('/api/auth/login', [
            'staff_id' => 'csh01',
            'password' => User::DEFAULT_PASSWORD,
        ]);

        $login->assertOk()
            ->assertJsonPath('user.staff_id', 'CSH01')
            ->assertJsonPath('device', null);

        $token = $login->json('token');

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('staff_id', 'CSH01');
    }

    public function test_cashier_without_email_can_login_using_staff_id_and_own_or_default_password(): void
    {
        User::query()->create([
            'staff_id' => 'CSH02',
            'name' => 'Seasonal Cashier',
            'email' => null,
            'password' => User::DEFAULT_PASSWORD,
            'role' => UserRole::Cashier,
            'is_active' => true,
        ]);

        $this->postJson('/api/auth/login', [
            'staff_id' => 'CSH02',
            'password' => '1269',
            'device_code' => 'REG1',
        ])->assertOk()
            ->assertJsonPath('user.staff_id', 'CSH02')
            ->assertJsonPath('user.email', null);
    }

    public function test_login_rejects_invalid_credentials_and_inactive_device(): void
    {
        $this->postJson('/api/auth/login', [
            'staff_id' => 'CSH01',
            'password' => 'wrong-password',
            'device_code' => 'REG1',
        ])->assertUnauthorized();

        $this->postJson('/api/auth/login', [
            'staff_id' => 'CSH01',
            'password' => User::DEFAULT_PASSWORD,
            'device_code' => 'UNKNOWN',
        ])->assertUnprocessable();

        Device::query()->where('code', 'REG1')->update(['is_active' => false]);

        $this->postJson('/api/auth/login', [
            'staff_id' => 'CSH01',
            'password' => User::DEFAULT_PASSWORD,
            'device_code' => 'REG1',
        ])->assertUnprocessable();
    }

    public function test_cashier_can_switch_user_via_pin_and_logs_audit_entry(): void
    {
        $cashier = User::query()->where('staff_id', 'CSH01')->firstOrFail();
        $token = $cashier->createToken('REG1')->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/auth/pin-switch', [
            'pin' => '2345',
            'device_code' => 'REG1',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.staff_id', 'SUP01')
            ->assertJsonPath('device.code', 'REG1');

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseHas('audit_logs', [
            'event_type' => 'pin_switch',
            'actor_user_id' => $cashier->id,
        ]);
    }

    public function test_verify_pin_allows_supervisor_and_rejects_cashier(): void
    {
        $cashier = User::query()->where('staff_id', 'CSH01')->firstOrFail();
        $token = $cashier->createToken('REG1')->plainTextToken;

        // Cashier PIN (0000) cannot override
        $this->withToken($token)->postJson('/api/auth/verify-pin', [
            'pin' => '0000',
            'action' => 'void_sale',
            'device_code' => 'REG1',
        ])->assertForbidden();

        // Wrong PIN
        $this->withToken($token)->postJson('/api/auth/verify-pin', [
            'pin' => '9999',
            'action' => 'void_sale',
            'device_code' => 'REG1',
        ])->assertUnauthorized();

        // Supervisor PIN (2345) succeeds
        $this->withToken($token)->postJson('/api/auth/verify-pin', [
            'pin' => '2345',
            'action' => 'void_sale',
            'device_code' => 'REG1',
        ])->assertOk()
            ->assertJsonPath('approved', true)
            ->assertJsonPath('approver.role', 'supervisor');

        $this->assertSame(2, AuditLog::query()->where('event_type', 'pin_override_failed')->count());
        $this->assertSame(1, AuditLog::query()->where('event_type', 'pin_override_verified')->count());
    }
}
