<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->integer('tax_rate_bps')->nullable();
            $table->boolean('track_inventory')->default(true);
            $table->boolean('is_favorite')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('updated_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE products ADD CONSTRAINT products_tax_rate_bps_non_negative CHECK (tax_rate_bps IS NULL OR tax_rate_bps >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
