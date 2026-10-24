<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('minimum_stock', 15, 3)->default(0)->after('stock');
            $table->boolean('tracks_stock')->default(false)->after('minimum_stock');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('ddt_id')->nullable()->after('product_id')->constrained('ddts')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->after('reason')->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable()->after('created_by');
            $table->index(['ddt_id', 'product_id']);
        });

        $movementBalances = DB::table('stock_movements')
            ->select('product_id')
            ->selectRaw("SUM(CASE WHEN direction = 'in' THEN quantity WHEN direction = 'out' THEN -quantity ELSE 0 END) AS balance")
            ->groupBy('product_id')
            ->pluck('balance', 'product_id');

        $timestamp = now();

        DB::table('products')
            ->select(['id', 'stock'])
            ->orderBy('id')
            ->chunkById(500, function ($products) use ($movementBalances, $timestamp) {
                $openingMovements = [];

                foreach ($products as $product) {
                    $openingBalance = round(
                        (float) $product->stock - (float) ($movementBalances[$product->id] ?? 0),
                        3
                    );

                    if (abs($openingBalance) < 0.001) {
                        continue;
                    }

                    $openingMovements[] = [
                        'product_id' => $product->id,
                        'direction' => $openingBalance > 0 ? 'in' : 'out',
                        'quantity' => abs($openingBalance),
                        'reason' => 'opening_balance',
                        'notes' => 'Saldo iniziale importato durante la migrazione magazzino',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }

                if ($openingMovements !== []) {
                    DB::table('stock_movements')->insert($openingMovements);
                }
            });
    }

    public function down(): void
    {
        DB::table('stock_movements')
            ->where('reason', 'opening_balance')
            ->where('notes', 'Saldo iniziale importato durante la migrazione magazzino')
            ->delete();

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['ddt_id', 'product_id']);
            $table->dropConstrainedForeignId('ddt_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('notes');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['minimum_stock', 'tracks_stock']);
        });
    }
};
