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
            $table->string('driver_signature_path')->nullable()->after('driver_signature');
            $table->string('recipient_signature_path')->nullable()->after('recipient_signature');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ddts', function (Blueprint $table) {
            $table->dropColumn(['driver_signature_path', 'recipient_signature_path']);
        });
    }
};
