<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_assistance_settings', function (Blueprint $table) {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->restrictOnDelete();
            $table->decimal('callout_fee', 10, 2);
            $table->unsignedInteger('callout_included_minutes');
            $table->decimal('hourly_rate', 10, 2);
            $table->unsignedInteger('expiring_days_threshold');
            $table->unsignedInteger('remaining_minutes_low_threshold');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_assistance_settings');
    }
};
