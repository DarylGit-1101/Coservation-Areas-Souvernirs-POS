<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->boolean('is_custom_item')->default(false);
            $table->string('product_name_snapshot', 150);
            $table->string('variant_name_snapshot', 100)->nullable();
            $table->string('sku_snapshot', 64)->nullable();
            $table->integer('quantity');
            $table->bigInteger('unit_price_cents');
            $table->bigInteger('unit_cost_cents')->default(0);
            $table->string('discount_type', 10)->nullable();
            $table->bigInteger('discount_value')->default(0);
            $table->bigInteger('discount_cents')->default(0);
            $table->integer('tax_rate_bps')->default(0);
            $table->bigInteger('tax_cents')->default(0);
            $table->bigInteger('line_total_cents');
            $table->timestampTz('created_at')->useCurrent();

            $table->index('sale_id');
            $table->index('product_variant_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_quantity_positive CHECK (quantity > 0)');
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_unit_price_non_negative CHECK (unit_price_cents >= 0)');
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_unit_cost_non_negative CHECK (unit_cost_cents >= 0)');
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_discount_non_negative CHECK (discount_cents >= 0)');
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_line_total_non_negative CHECK (line_total_cents >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
