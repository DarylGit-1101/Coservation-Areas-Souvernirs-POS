<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignId('opened_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('open')->index();
            $table->bigInteger('opening_float_cents')->default(0);
            $table->bigInteger('expected_cash_cents')->nullable();
            $table->bigInteger('counted_cash_cents')->nullable();
            $table->bigInteger('variance_cents')->nullable();
            $table->timestampTz('opened_at');
            $table->timestampTz('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->index(['device_id', 'opened_at']);
        });

        DB::statement("CREATE UNIQUE INDEX shifts_one_open_per_device_unique ON shifts (device_id) WHERE status = 'open'");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_opening_float_non_negative CHECK (opening_float_cents >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
