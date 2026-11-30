<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_settings', function (Blueprint $table) {
            $table->id();
            $table->string('shop_name', 150);
            $table->char('currency_code', 3)->default('MYR');
            $table->string('tax_mode', 20)->default('inclusive');
            $table->integer('default_tax_rate_bps')->default(0);
            $table->text('receipt_header')->nullable();
            $table->text('receipt_footer')->nullable();
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE shop_settings ADD CONSTRAINT shop_settings_tax_rate_bps_non_negative CHECK (default_tax_rate_bps >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_settings');
    }
};
