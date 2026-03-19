<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'ddt_goods_appearances',
            'ddt_transportation_methods',
            'ddt_freight_types',
            'ddt_reasons',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->boolean('is_default')->default(false)->after('is_active');
            });

            $firstActiveId = DB::table($tableName)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->value('id');

            if ($firstActiveId) {
                DB::table($tableName)
                    ->where('id', $firstActiveId)
                    ->update(['is_default' => true]);
            }
        }
    }

    public function down(): void
    {
        foreach ([
            'ddt_goods_appearances',
            'ddt_transportation_methods',
            'ddt_freight_types',
            'ddt_reasons',
        ] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('is_default');
            });
        }
    }
};
