<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->index('deleted_at');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index('category_id');
            $table->index('deleted_at');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->index('product_id');
            $table->index('deleted_at');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->index('paired_device_id');
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->index('opened_by_user_id');
            $table->index('closed_by_user_id');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->index('device_id');
            $table->index('cashier_id');
            $table->index('voided_by_user_id');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index('user_id');
            $table->index('created_at');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index('actor_user_id');
            $table->index('approver_user_id');
            $table->index('device_id');
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE devices ADD CONSTRAINT devices_no_self_pairing CHECK (paired_device_id IS NULL OR paired_device_id <> id)');
            DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_counted_cash_non_negative CHECK (counted_cash_cents IS NULL OR counted_cash_cents >= 0)');
            DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_cart_discount_value_non_negative CHECK (cart_discount_value >= 0)');
            DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_tax_total_non_negative CHECK (tax_total_cents >= 0)');
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_discount_value_non_negative CHECK (discount_value >= 0)');
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_tax_rate_bps_non_negative CHECK (tax_rate_bps >= 0)');
            DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_tax_cents_non_negative CHECK (tax_cents >= 0)');

            DB::statement(<<<'SQL'
                CREATE OR REPLACE FUNCTION prevent_append_only_mutation()
                RETURNS TRIGGER AS $$
                BEGIN
                    RAISE EXCEPTION 'Table % is append-only; % operations are prohibited.', TG_TABLE_NAME, TG_OP
                        USING ERRCODE = 'integrity_constraint_violation';
                END;
                $$ LANGUAGE plpgsql;
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER audit_logs_immutable_trigger
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW
                EXECUTE FUNCTION prevent_append_only_mutation();
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER stock_movements_immutable_trigger
                BEFORE UPDATE OR DELETE ON stock_movements
                FOR EACH ROW
                EXECUTE FUNCTION prevent_append_only_mutation();
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::statement(<<<'SQL'
                CREATE TRIGGER audit_logs_prevent_update
                BEFORE UPDATE ON audit_logs
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Table audit_logs is append-only; UPDATE operations are prohibited.');
                END;
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER audit_logs_prevent_delete
                BEFORE DELETE ON audit_logs
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Table audit_logs is append-only; DELETE operations are prohibited.');
                END;
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER stock_movements_prevent_update
                BEFORE UPDATE ON stock_movements
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Table stock_movements is append-only; UPDATE operations are prohibited.');
                END;
            SQL);

            DB::statement(<<<'SQL'
                CREATE TRIGGER stock_movements_prevent_delete
                BEFORE DELETE ON stock_movements
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Table stock_movements is append-only; DELETE operations are prohibited.');
                END;
            SQL);
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS audit_logs_immutable_trigger ON audit_logs');
            DB::statement('DROP TRIGGER IF EXISTS stock_movements_immutable_trigger ON stock_movements');
            DB::statement('DROP FUNCTION IF EXISTS prevent_append_only_mutation()');

            DB::statement('ALTER TABLE sale_items DROP CONSTRAINT IF EXISTS sale_items_tax_cents_non_negative');
            DB::statement('ALTER TABLE sale_items DROP CONSTRAINT IF EXISTS sale_items_tax_rate_bps_non_negative');
            DB::statement('ALTER TABLE sale_items DROP CONSTRAINT IF EXISTS sale_items_discount_value_non_negative');
            DB::statement('ALTER TABLE sales DROP CONSTRAINT IF EXISTS sales_tax_total_non_negative');
            DB::statement('ALTER TABLE sales DROP CONSTRAINT IF EXISTS sales_cart_discount_value_non_negative');
            DB::statement('ALTER TABLE shifts DROP CONSTRAINT IF EXISTS shifts_counted_cash_non_negative');
            DB::statement('ALTER TABLE devices DROP CONSTRAINT IF EXISTS devices_no_self_pairing');
        } elseif ($driver === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS audit_logs_prevent_update');
            DB::statement('DROP TRIGGER IF EXISTS audit_logs_prevent_delete');
            DB::statement('DROP TRIGGER IF EXISTS stock_movements_prevent_update');
            DB::statement('DROP TRIGGER IF EXISTS stock_movements_prevent_delete');
        }

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['actor_user_id']);
            $table->dropIndex(['approver_user_id']);
            $table->dropIndex(['device_id']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropIndex(['created_at']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['device_id']);
            $table->dropIndex(['cashier_id']);
            $table->dropIndex(['voided_by_user_id']);
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropIndex(['opened_by_user_id']);
            $table->dropIndex(['closed_by_user_id']);
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropIndex(['paired_device_id']);
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex(['product_id']);
            $table->dropIndex(['deleted_at']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['category_id']);
            $table->dropIndex(['deleted_at']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
        });
    }
};
