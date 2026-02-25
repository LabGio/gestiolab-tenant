<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Legacy migration kept for ordering compatibility.
        // Suppliers are now stored in the unified subjects table.
    }

    public function down(): void
    {
        // no-op
    }
};
