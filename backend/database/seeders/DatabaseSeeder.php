<?php

namespace Database\Seeders;

use App\Enums\DeviceType;
use App\Enums\StockMovementReason;
use App\Enums\TaxMode;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Device;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShopSetting;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        ShopSetting::query()->firstOrCreate(
            ['id' => 1],
            [
                'shop_name' => 'Conservation Areas Souvenir Shop',
                'currency_code' => 'MYR',
                'tax_mode' => TaxMode::Inclusive,
                'default_tax_rate_bps' => 0,
                'receipt_header' => 'Thank you for supporting wildlife conservation!',
                'receipt_footer' => 'All proceeds help protect local conservation areas.',
            ]
        );

        $admin = User::query()->updateOrCreate(
            ['staff_id' => 'ADM01'],
            [
                'name' => 'Shop Admin',
                'email' => 'admin@conservation-pos.local',
                'password' => User::DEFAULT_PASSWORD,
                'role' => UserRole::Admin,
                'pin_hash' => Hash::make('1234'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        User::query()->updateOrCreate(
            ['staff_id' => 'SUP01'],
            [
                'name' => 'Shift Supervisor',
                'email' => 'supervisor@conservation-pos.local',
                'password' => User::DEFAULT_PASSWORD,
                'role' => UserRole::Supervisor,
                'pin_hash' => Hash::make('2345'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        User::query()->updateOrCreate(
            ['staff_id' => 'CSH01'],
            [
                'name' => 'Counter Cashier',
                'email' => 'cashier@conservation-pos.local',
                'password' => User::DEFAULT_PASSWORD,
                'role' => UserRole::Cashier,
                'pin_hash' => Hash::make('0000'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        Device::query()->firstOrCreate(
            ['code' => 'REG1'],
            [
                'name' => 'Main Counter #1',
                'type' => DeviceType::Register,
                'is_active' => true,
            ]
        );

        $categories = [
            ['slug' => 'apparel', 'name' => 'Apparel', 'color' => '#2E7D32', 'sort_order' => 1],
            ['slug' => 'magnets-pins', 'name' => 'Magnets & Pins', 'color' => '#1565C0', 'sort_order' => 2],
            ['slug' => 'postcards-books', 'name' => 'Postcards & Books', 'color' => '#6A1B9A', 'sort_order' => 3],
            ['slug' => 'drinks-snacks', 'name' => 'Drinks & Snacks', 'color' => '#EF6C00', 'sort_order' => 4],
        ];

        $categoryModels = [];
        foreach ($categories as $cat) {
            $categoryModels[$cat['slug']] = Category::query()->firstOrCreate(
                ['slug' => $cat['slug']],
                $cat + ['is_active' => true]
            );
        }

        $catalog = [
            [
                'category' => 'apparel',
                'name' => 'Rainforest Conservation Tee',
                'is_favorite' => false,
                'variants' => [
                    ['name' => 'Medium / Forest Green', 'sku' => 'TEE-RF-M', 'barcode' => '9550000000011', 'price_cents' => 4500, 'cost_cents' => 1800, 'initial_stock' => 25],
                    ['name' => 'Large / Forest Green', 'sku' => 'TEE-RF-L', 'barcode' => '9550000000012', 'price_cents' => 4500, 'cost_cents' => 1800, 'initial_stock' => 20],
                ],
            ],
            [
                'category' => 'magnets-pins',
                'name' => 'Hornbill Fridge Magnet',
                'is_favorite' => true,
                'variants' => [
                    ['name' => 'Default', 'sku' => 'MAG-HB-01', 'barcode' => '9550000000021', 'price_cents' => 1200, 'cost_cents' => 350, 'initial_stock' => 60],
                ],
            ],
            [
                'category' => 'postcards-books',
                'name' => 'Wildlife Trail Postcard Set',
                'is_favorite' => true,
                'variants' => [
                    ['name' => 'Default', 'sku' => 'POST-WT-01', 'barcode' => '9550000000031', 'price_cents' => 850, 'cost_cents' => 200, 'initial_stock' => 80],
                ],
            ],
            [
                'category' => 'drinks-snacks',
                'name' => 'Mineral Water 500ml',
                'is_favorite' => true,
                'variants' => [
                    ['name' => 'Default', 'sku' => 'DRK-WTR-500', 'barcode' => '9550000000041', 'price_cents' => 300, 'cost_cents' => 90, 'initial_stock' => 100],
                ],
            ],
        ];

        foreach ($catalog as $item) {
            $product = Product::query()->firstOrCreate(
                ['name' => $item['name']],
                [
                    'category_id' => $categoryModels[$item['category']]->id,
                    'track_inventory' => true,
                    'is_favorite' => $item['is_favorite'],
                    'is_active' => true,
                ]
            );

            foreach ($item['variants'] as $variantData) {
                $initialStock = $variantData['initial_stock'];
                unset($variantData['initial_stock']);

                $variant = ProductVariant::query()->firstOrCreate(
                    ['sku' => $variantData['sku']],
                    $variantData + [
                        'product_id' => $product->id,
                        'low_stock_threshold' => 5,
                        'is_active' => true,
                    ]
                );

                if ($variant->stockMovements()->doesntExist()) {
                    StockMovement::query()->create([
                        'product_variant_id' => $variant->id,
                        'quantity_delta' => $initialStock,
                        'reason' => StockMovementReason::Restock,
                        'reference_type' => 'initial_seed',
                        'user_id' => $admin->id,
                        'notes' => 'Initial opening stock',
                        'occurred_at' => now(),
                    ]);
                }
            }
        }
    }
}
