<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('staff_id', 32)->nullable()->after('id');
            $table->string('email')->nullable()->change();
        });

        $presetByEmail = [
            'admin@conservation-pos.local' => 'ADM01',
            'supervisor@conservation-pos.local' => 'SUP01',
            'cashier@conservation-pos.local' => 'CSH01',
        ];

        $users = DB::table('users')->select(['id', 'email', 'staff_id'])->get();
        foreach ($users as $user) {
            if (! empty($user->staff_id)) {
                continue;
            }

            $code = ($user->email && isset($presetByEmail[$user->email]))
                ? $presetByEmail[$user->email]
                : 'STF'.str_pad((string) $user->id, 3, '0', STR_PAD_LEFT);

            DB::table('users')->where('id', $user->id)->update(['staff_id' => $code]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('staff_id', 32)->nullable(false)->change();
            $table->unique('staff_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['staff_id']);
            $table->dropColumn('staff_id');
        });
    }
};
