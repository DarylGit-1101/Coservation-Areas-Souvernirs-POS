<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name', 100)->default('Default');
            $table->string('sku', 64);
            $table->string('barcode', 64)->nullable();
            $table->bigInteger('price_cents');
            $table->bigInteger('cost_cents')->default(0);
            $table->integer('low_stock_threshold')->default(5);
            $table->boolean('is_active')->default(true)->index();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('updated_at');
        });

        DB::statement('CREATE UNIQUE INDEX product_variants_sku_active_unique ON product_variants (sku) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX product_variants_barcode_active_unique ON product_variants (barcode) WHERE barcode IS NOT NULL AND deleted_at IS NULL');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE product_variants ADD CONSTRAINT product_variants_price_cents_non_negative CHECK (price_cents >= 0)');
            DB::statement('ALTER TABLE product_variants ADD CONSTRAINT product_variants_cost_cents_non_negative CHECK (cost_cents >= 0)');
            DB::statement('ALTER TABLE product_variants ADD CONSTRAINT product_variants_low_stock_threshold_non_negative CHECK (low_stock_threshold >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
