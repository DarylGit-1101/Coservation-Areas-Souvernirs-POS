<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 16)->unique();
            $table->string('name', 100);
            $table->string('type', 20)->default('register');
            $table->uuid('paired_device_id')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampTz('last_synced_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestampsTz();
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->foreign('paired_device_id')
                ->references('id')
                ->on('devices')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
