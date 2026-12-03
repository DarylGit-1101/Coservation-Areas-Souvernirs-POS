<?php

namespace Tests\Feature;

use App\Enums\StockMovementReason;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosBootstrapApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_bootstrap_requires_authentication(): void
    {
        $this->getJson('/api/pos/bootstrap')->assertUnauthorized();
    }

    public function test_bootstrap_returns_catalog_settings_devices_and_integer_stock(): void
    {
        $cashier = User::query()->where('email', 'cashier@conservation-pos.local')->firstOrFail();

        $response = $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/pos/bootstrap');

        $response->assertOk()
            ->assertJsonStructure([
                'server_time',
                'shop_settings' => ['shop_name', 'currency_code', 'tax_mode', 'default_tax_rate_bps'],
                'categories',
                'products' => [
                    '*' => [
                        'id',
                        'category_id',
                        'name',
                        'track_inventory',
                        'is_favorite',
                        'variants' => [
                            '*' => ['id', 'sku', 'barcode', 'price_cents', 'cost_cents', 'stock_on_hand'],
                        ],
                    ],
                ],
                'devices',
                'deleted' => ['category_ids', 'product_ids', 'variant_ids'],
            ])
            ->assertJsonPath('shop_settings.currency_code', 'MYR')
            ->assertJsonPath('shop_settings.tax_mode', 'inclusive');

        $products = collect($response->json('products'));
        $magnet = $products->firstWhere('name', 'Hornbill Fridge Magnet');
        $this->assertNotNull($magnet);
        $this->assertSame(1200, $magnet['variants'][0]['price_cents']);
        $this->assertSame(60, $magnet['variants'][0]['stock_on_hand']);
    }

    public function test_bootstrap_supports_updated_since_delta_and_soft_deletes(): void
    {
        $cashier = User::query()->where('email', 'cashier@conservation-pos.local')->firstOrFail();

        $since = now()->addMinute();
        $product = Product::query()->where('name', 'Mineral Water 500ml')->firstOrFail();
        $this->travelTo($since->copy()->addSeconds(5));
        $product->delete();

        $response = $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/pos/bootstrap?updated_since='.urlencode($since->toIso8601String()));

        $response->assertOk()
            ->assertJsonCount(0, 'products')
            ->assertJsonPath('deleted.product_ids.0', $product->id);
    }

    public function test_bootstrap_delta_includes_stock_movements_and_deactivated_items(): void
    {
        $cashier = User::query()->where('email', 'cashier@conservation-pos.local')->firstOrFail();

        $since = now()->addMinute();
        $this->travelTo($since->copy()->addSeconds(5));

        // Record a stock movement without touching Product or ProductVariant directly
        $magnetVariant = ProductVariant::query()->where('sku', 'MAG-HB-01')->firstOrFail();
        StockMovement::query()->create([
            'product_variant_id' => $magnetVariant->id,
            'quantity_delta' => -4,
            'reason' => StockMovementReason::Sale,
            'occurred_at' => now(),
        ]);

        // Deactivate (not soft-delete) another product
        $waterProduct = Product::query()->where('name', 'Mineral Water 500ml')->firstOrFail();
        $waterProduct->update(['is_active' => false]);

        $response = $this->actingAs($cashier, 'sanctum')
            ->getJson('/api/pos/bootstrap?updated_since='.urlencode($since->toIso8601String()));

        $response->assertOk()
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.name', 'Hornbill Fridge Magnet')
            ->assertJsonPath('products.0.variants.0.stock_on_hand', 56);

        $this->assertContains($waterProduct->id, $response->json('deleted.product_ids'));
    }
}
