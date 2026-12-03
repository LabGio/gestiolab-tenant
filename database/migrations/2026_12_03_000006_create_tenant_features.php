<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_features', function (Blueprint $table) {
            $table->foreignId('tenant_id')->primary()->constrained('tenants')->restrictOnDelete();
            $table->boolean('ddt_from_invoice');
            $table->boolean('workorder');
            $table->boolean('assistance');
            $table->boolean('accounting');
            $table->boolean('fatturapa_send');
            $table->boolean('third_party');
            $table->boolean('sales_agents');
            $table->boolean('agenda');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_features');
    }
};
