<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE products MODIFY stock DECIMAL(15,3) NOT NULL DEFAULT 0');
            DB::statement('ALTER TABLE received_invoice_lines MODIFY inventory_qty DECIMAL(15,3) NULL');
            DB::statement('ALTER TABLE stock_movements MODIFY quantity DECIMAL(15,3) NOT NULL');
            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE products ALTER COLUMN stock TYPE NUMERIC(15,3) USING stock::numeric(15,3)');
            DB::statement('ALTER TABLE products ALTER COLUMN stock SET DEFAULT 0');
            DB::statement('ALTER TABLE received_invoice_lines ALTER COLUMN inventory_qty TYPE NUMERIC(15,3) USING inventory_qty::numeric(15,3)');
            DB::statement('ALTER TABLE stock_movements ALTER COLUMN quantity TYPE NUMERIC(15,3) USING quantity::numeric(15,3)');
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE products MODIFY stock INT NOT NULL DEFAULT 0');
            DB::statement('ALTER TABLE received_invoice_lines MODIFY inventory_qty INT NULL');
            DB::statement('ALTER TABLE stock_movements MODIFY quantity INT NOT NULL');
            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE products ALTER COLUMN stock TYPE INTEGER USING FLOOR(stock)');
            DB::statement('ALTER TABLE products ALTER COLUMN stock SET DEFAULT 0');
            DB::statement('ALTER TABLE received_invoice_lines ALTER COLUMN inventory_qty TYPE INTEGER USING FLOOR(inventory_qty)');
            DB::statement('ALTER TABLE stock_movements ALTER COLUMN quantity TYPE INTEGER USING FLOOR(quantity)');
        }
    }
};
