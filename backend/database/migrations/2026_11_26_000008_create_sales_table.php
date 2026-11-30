<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('receipt_number', 40)->unique();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignUuid('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('completed')->index();
            $table->char('currency_code', 3)->default('MYR');
            $table->string('tax_mode', 20)->default('inclusive');
            $table->bigInteger('subtotal_cents');
            $table->bigInteger('discount_total_cents')->default(0);
            $table->string('cart_discount_type', 10)->nullable();
            $table->bigInteger('cart_discount_value')->default(0);
            $table->bigInteger('tax_total_cents')->default(0);
            $table->bigInteger('donation_cents')->default(0);
            $table->bigInteger('grand_total_cents');
            $table->bigInteger('paid_total_cents');
            $table->bigInteger('change_cents')->default(0);
            $table->boolean('sync_discrepancy')->default(false)->index();
            $table->bigInteger('server_calculated_total_cents')->nullable();
            $table->timestampTz('sold_at')->index();
            $table->timestampTz('synced_at')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->index(['shift_id', 'sold_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_subtotal_non_negative CHECK (subtotal_cents >= 0)');
            DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_discount_total_non_negative CHECK (discount_total_cents >= 0)');
            DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_donation_non_negative CHECK (donation_cents >= 0)');
            DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_grand_total_non_negative CHECK (grand_total_cents >= 0)');
            DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_paid_total_non_negative CHECK (paid_total_cents >= 0)');
            DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_change_non_negative CHECK (change_cents >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
