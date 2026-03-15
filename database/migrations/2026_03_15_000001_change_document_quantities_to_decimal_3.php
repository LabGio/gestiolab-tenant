<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        $documentTables = [
            'order_items',
            'quote_items',
            'ddt_items',
            'invoice_items',
            'credit_note_items',
            'inbound_ddt_items',
        ];

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            foreach ($documentTables as $table) {
                DB::statement("ALTER TABLE {$table} MODIFY quantity DECIMAL(10,3) NOT NULL");
            }
            return;
        }

        if ($driver === 'pgsql') {
            foreach ($documentTables as $table) {
                DB::statement("ALTER TABLE {$table} ALTER COLUMN quantity TYPE NUMERIC(10,3) USING quantity::numeric(10,3)");
            }
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE order_items MODIFY quantity INT NOT NULL');
            DB::statement('ALTER TABLE quote_items MODIFY quantity INT NOT NULL');
            DB::statement('ALTER TABLE ddt_items MODIFY quantity DECIMAL(10,2) NOT NULL');
            DB::statement('ALTER TABLE invoice_items MODIFY quantity INT NOT NULL');
            DB::statement('ALTER TABLE credit_note_items MODIFY quantity INT NOT NULL');
            DB::statement('ALTER TABLE inbound_ddt_items MODIFY quantity DECIMAL(10,2) NOT NULL');
            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE order_items ALTER COLUMN quantity TYPE INTEGER USING FLOOR(quantity)');
            DB::statement('ALTER TABLE quote_items ALTER COLUMN quantity TYPE INTEGER USING FLOOR(quantity)');
            DB::statement('ALTER TABLE ddt_items ALTER COLUMN quantity TYPE NUMERIC(10,2) USING quantity::numeric(10,2)');
            DB::statement('ALTER TABLE invoice_items ALTER COLUMN quantity TYPE INTEGER USING FLOOR(quantity)');
            DB::statement('ALTER TABLE credit_note_items ALTER COLUMN quantity TYPE INTEGER USING FLOOR(quantity)');
            DB::statement('ALTER TABLE inbound_ddt_items ALTER COLUMN quantity TYPE NUMERIC(10,2) USING quantity::numeric(10,2)');
        }
    }
};
