<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->foreignId('nature_id')
                ->nullable()
                ->after('vat_rate')
                ->constrained('nature')
                ->nullOnDelete();
        });

        Schema::table('ddt_items', function (Blueprint $table) {
            $table->foreignId('nature_id')
                ->nullable()
                ->after('vat_rate')
                ->constrained('nature')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('nature_id');
        });

        Schema::table('ddt_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('nature_id');
        });
    }
};
