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
        Schema::create('ddts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')
                  ->constrained('subjects')
                  ->cascadeOnDelete();

            $table->string('ddt_number')->nullable();

            $table->date('ddt_date');
            $table->decimal('total', 10, 2)->default(0);
            $table->string('status')->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ddts');
    }
};
