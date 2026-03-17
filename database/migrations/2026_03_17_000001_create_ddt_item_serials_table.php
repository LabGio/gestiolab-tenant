<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ddt_item_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ddt_item_id')
                ->constrained('ddt_items')
                ->cascadeOnDelete();
            $table->foreignId('product_serial_id')
                ->constrained('product_serials')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['ddt_item_id', 'product_serial_id'], 'ddt_item_serial_unique');
            $table->index(['product_serial_id'], 'ddt_item_serial_product_serial_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ddt_item_serials');
    }
};
