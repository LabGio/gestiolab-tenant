<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ddts', function (Blueprint $table) {
            $table->unsignedInteger('packages_count')->nullable()->after('status');
            $table->string('goods_appearance')->nullable()->after('packages_count');
            $table->string('transportation_method')->nullable()->after('goods_appearance');
            $table->string('freight_type')->nullable()->after('transportation_method');
            $table->text('reason')->nullable()->after('freight_type');
            $table->text('driver_signature')->nullable()->after('reason');
            $table->text('recipient_signature')->nullable()->after('driver_signature');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ddts', function (Blueprint $table) {
            $table->dropColumn([
                'packages_count',
                'goods_appearance',
                'transportation_method',
                'freight_type',
                'reason',
                'driver_signature',
                'recipient_signature',
            ]);
        });
    }
};
