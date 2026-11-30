<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('method', 20)->index();
            $table->bigInteger('amount_cents');
            $table->bigInteger('tendered_cents')->nullable();
            $table->string('reference', 100)->nullable();
            $table->timestampTz('paid_at');
            $table->timestampTz('created_at')->useCurrent();

            $table->index('sale_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_positive CHECK (amount_cents > 0)');
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_tendered_non_negative CHECK (tendered_cents IS NULL OR tendered_cents >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
