<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_subscriptions', function (Blueprint $table) {
            $table->enum('extra_billing_mode', ['invoice_immediate', 'defer_to_next_subscription'])
                ->default('invoice_immediate')
                ->after('negative_minutes_limit');

            $table->enum('expiration_policy', ['expire', 'rollover'])
                ->default('expire')
                ->after('extra_billing_mode');

            $table->integer('deferred_minutes')
                ->default(0)
                ->after('remaining_minutes')
                ->comment('Minuti extra da scalare al prossimo rinnovo (se extra_billing_mode=defer_to_next_subscription)');

            $table->timestamp('notified_expiring_at')->nullable()->after('status');
            $table->timestamp('notified_depleted_at')->nullable()->after('notified_expiring_at');
        });
    }

    public function down(): void
    {
        Schema::table('customer_subscriptions', function (Blueprint $table) {
            $table->dropColumn([
                'extra_billing_mode',
                'expiration_policy',
                'deferred_minutes',
                'notified_expiring_at',
                'notified_depleted_at',
            ]);
        });
    }
};
