<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('is_third_party_principal')->default(false)->after('status');
        });

        Schema::create('third_party_price_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('principal_customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('processing_type')->nullable();
            $table->decimal('unit_price', 10, 2);
            $table->string('currency', 3)->default('EUR');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique([
                'principal_customer_id',
                'product_id',
                'processing_type',
                'valid_from',
            ], 'tp_price_lists_unique');
        });

        Schema::create('inbound_ddts', function (Blueprint $table) {
            $table->id();
            $table->string('document_number')->unique();
            $table->date('document_date');
            $table->foreignId('principal_customer_id')->constrained('customers')->cascadeOnDelete();
            $table->string('status')->default('open');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('inbound_ddt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inbound_ddt_id')->constrained('inbound_ddts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->string('batch')->nullable();
            $table->text('line_notes')->nullable();
            $table->timestamps();
        });

        Schema::table('ddts', function (Blueprint $table) {
            $table->string('ddt_type')->default('normal')->after('status');
            $table->foreignId('inbound_ddt_id')->nullable()->after('ddt_type')->constrained('inbound_ddts')->nullOnDelete();
            $table->foreignId('principal_customer_id')->nullable()->after('inbound_ddt_id')->constrained('customers')->nullOnDelete();
        });

        Schema::table('ddt_items', function (Blueprint $table) {
            $table->string('processing_type')->nullable()->after('subtotal');
            $table->foreignId('third_party_price_list_id')->nullable()->after('processing_type')->constrained('third_party_price_lists')->nullOnDelete();
            $table->boolean('price_manually_overridden')->default(false)->after('third_party_price_list_id');
        });
    }

    public function down(): void
    {
        Schema::table('ddt_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('third_party_price_list_id');
            $table->dropColumn(['processing_type', 'price_manually_overridden']);
        });

        Schema::table('ddts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inbound_ddt_id');
            $table->dropConstrainedForeignId('principal_customer_id');
            $table->dropColumn('ddt_type');
        });

        Schema::dropIfExists('inbound_ddt_items');
        Schema::dropIfExists('inbound_ddts');
        Schema::dropIfExists('third_party_price_lists');

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('is_third_party_principal');
        });
    }
};
