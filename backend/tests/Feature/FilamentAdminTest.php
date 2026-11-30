<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilamentAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_load_all_filament_resource_pages(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('role', UserRole::Admin)->firstOrFail();

        $urls = [
            '/admin',
            '/admin/categories',
            '/admin/products',
            '/admin/stock-movements',
            '/admin/sales',
            '/admin/shifts',
            '/admin/devices',
            '/admin/users',
            '/admin/shop-settings',
            '/admin/audit-logs',
        ];

        foreach ($urls as $url) {
            $this->actingAs($admin)
                ->get($url)
                ->assertOk();
        }
    }

    public function test_cashier_is_forbidden_from_filament_admin(): void
    {
        $this->seed(DatabaseSeeder::class);

        $cashier = User::query()->where('role', UserRole::Cashier)->firstOrFail();

        $this->actingAs($cashier)
            ->get('/admin')
            ->assertForbidden();
    }
}
