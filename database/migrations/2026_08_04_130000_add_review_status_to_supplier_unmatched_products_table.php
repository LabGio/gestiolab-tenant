<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_unmatched_products', function (Blueprint $table) {
            $table->string('status', 20)->default('open')->after('description');
            $table->timestamp('resolved_at')->nullable()->after('last_seen_at');
            $table->foreignId('resolved_product_id')->nullable()->after('resolved_at')
                ->constrained('products')
                ->nullOnDelete();

            $table->index(['status'], 'idx_supplier_unmatched_status');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_unmatched_products', function (Blueprint $table) {
            $table->dropIndex('idx_supplier_unmatched_status');
            $table->dropConstrainedForeignId('resolved_product_id');
            $table->dropColumn(['status', 'resolved_at']);
        });
    }
};
