<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('received_invoice_lines', function (Blueprint $table) {
            $table->string('match_strategy', 40)->nullable()->after('product_id');
            $table->decimal('match_confidence', 5, 2)->nullable()->after('match_strategy');
            $table->text('match_explanation')->nullable()->after('match_confidence');

            $table->index(['match_strategy'], 'idx_received_invoice_lines_match_strategy');
        });
    }

    public function down(): void
    {
        Schema::table('received_invoice_lines', function (Blueprint $table) {
            $table->dropIndex('idx_received_invoice_lines_match_strategy');
            $table->dropColumn(['match_strategy', 'match_confidence', 'match_explanation']);
        });
    }
};
