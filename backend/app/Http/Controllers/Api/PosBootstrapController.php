<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Device;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShopSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PosBootstrapController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'updated_since' => ['nullable', 'date'],
        ]);

        $updatedSince = isset($validated['updated_since'])
            ? Carbon::parse($validated['updated_since'])
            : null;

        $settings = ShopSetting::current();

        $categoriesQuery = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($updatedSince !== null) {
            $categoriesQuery->where('updated_at', '>=', $updatedSince);
        }

        $categories = $categoriesQuery->get()->map(fn (Category $category): array => [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'color' => $category->color,
            'sort_order' => $category->sort_order,
            'updated_at' => $category->updated_at?->toIso8601String(),
        ]);

        $productsQuery = Product::query()
            ->where('is_active', true)
            ->with([
                'variants' => fn ($query) => $query
                    ->where('is_active', true)
                    ->withSum('stockMovements as stock_on_hand', 'quantity_delta')
                    ->orderBy('id'),
            ])
            ->orderBy('name');

        if ($updatedSince !== null) {
            $productsQuery->where(function ($query) use ($updatedSince): void {
                $query->where('updated_at', '>=', $updatedSince)
                    ->orWhereHas('variants', fn ($vq) => $vq->where('updated_at', '>=', $updatedSince))
                    ->orWhereHas('variants.stockMovements', function ($sq) use ($updatedSince): void {
                        $sq->where('created_at', '>=', $updatedSince)
                            ->orWhere('occurred_at', '>=', $updatedSince);
                    });
            });
        }

        $products = $productsQuery->get()->map(fn (Product $product): array => [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'name' => $product->name,
            'description' => $product->description,
            'image_path' => $product->image_path,
            'tax_rate_bps' => $product->tax_rate_bps,
            'track_inventory' => $product->track_inventory,
            'is_favorite' => $product->is_favorite,
            'updated_at' => $product->updated_at?->toIso8601String(),
            'variants' => $product->variants->map(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'product_id' => $variant->product_id,
                'name' => $variant->name,
                'sku' => $variant->sku,
                'barcode' => $variant->barcode,
                'price_cents' => (int) $variant->price_cents,
                'cost_cents' => (int) $variant->cost_cents,
                'low_stock_threshold' => (int) $variant->low_stock_threshold,
                'stock_on_hand' => (int) ($variant->stock_on_hand ?? 0),
                'updated_at' => $variant->updated_at?->toIso8601String(),
            ])->values(),
        ]);

        $devices = Device::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(fn (Device $device): array => [
                'id' => $device->id,
                'code' => $device->code,
                'name' => $device->name,
                'type' => $device->type->value,
                'paired_device_id' => $device->paired_device_id,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'last_synced_at' => $device->last_synced_at?->toIso8601String(),
            ]);

        $deleted = [
            'category_ids' => [],
            'product_ids' => [],
            'variant_ids' => [],
        ];

        if ($updatedSince !== null) {
            $deleted['category_ids'] = Category::withTrashed()
                ->where(function ($query) use ($updatedSince): void {
                    $query->where('deleted_at', '>=', $updatedSince)
                        ->orWhere(fn ($dq) => $dq->where('is_active', false)->where('updated_at', '>=', $updatedSince));
                })
                ->pluck('id')
                ->all();

            $deleted['product_ids'] = Product::withTrashed()
                ->where(function ($query) use ($updatedSince): void {
                    $query->where('deleted_at', '>=', $updatedSince)
                        ->orWhere(fn ($dq) => $dq->where('is_active', false)->where('updated_at', '>=', $updatedSince));
                })
                ->pluck('id')
                ->all();

            $deleted['variant_ids'] = ProductVariant::withTrashed()
                ->where(function ($query) use ($updatedSince): void {
                    $query->where('deleted_at', '>=', $updatedSince)
                        ->orWhere(fn ($dq) => $dq->where('is_active', false)->where('updated_at', '>=', $updatedSince));
                })
                ->pluck('id')
                ->all();
        }

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'shop_settings' => $settings ? [
                'shop_name' => $settings->shop_name,
                'currency_code' => $settings->currency_code,
                'tax_mode' => $settings->tax_mode->value,
                'default_tax_rate_bps' => (int) $settings->default_tax_rate_bps,
                'receipt_header' => $settings->receipt_header,
                'receipt_footer' => $settings->receipt_footer,
            ] : null,
            'categories' => $categories,
            'products' => $products,
            'devices' => $devices,
            'deleted' => $deleted,
        ]);
    }
}
