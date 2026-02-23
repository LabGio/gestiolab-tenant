<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('processing_types')) {
            Schema::create('processing_types', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->string('code', 50)->nullable()->unique();
                $table->boolean('is_active')->default(true);
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('third_party_price_lists', function (Blueprint $table) {
            // Ensure dedicated indexes exist for FK columns before replacing old composite unique.
            // Otherwise MySQL can block dropUnique() because that index is reused by FK constraints.
            $table->index('principal_customer_id', 'tpl_principal_customer_id_idx');
            $table->index('product_id', 'tpl_product_id_idx');
        });

        if (!Schema::hasColumn('third_party_price_lists', 'processing_type_id')) {
            Schema::table('third_party_price_lists', function (Blueprint $table) {
                $table->foreignId('processing_type_id')
                    ->nullable()
                    ->after('product_id')
                    ->constrained('processing_types')
                    ->nullOnDelete();
            });
        }

        Schema::table('third_party_price_lists', function (Blueprint $table) {
            try {
                $table->dropUnique('tp_price_lists_unique');
            } catch (Throwable $e) {
                // already dropped or not present
            }

            try {
                $table->unique([
                    'principal_customer_id',
                    'product_id',
                    'processing_type_id',
                    'valid_from',
                ], 'tp_price_lists_unique_v2');
            } catch (Throwable $e) {
                // already created
            }
        });

        if (!Schema::hasColumn('ddt_items', 'processing_type_id')) {
            Schema::table('ddt_items', function (Blueprint $table) {
                $table->foreignId('processing_type_id')
                    ->nullable()
                    ->after('processing_type')
                    ->constrained('processing_types')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ddt_items', 'processing_type_id')) {
            Schema::table('ddt_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('processing_type_id');
            });
        }

        Schema::table('third_party_price_lists', function (Blueprint $table) {
            try {
                $table->dropUnique('tp_price_lists_unique_v2');
            } catch (Throwable $e) {
                // already dropped or absent
            }
        });

        if (Schema::hasColumn('third_party_price_lists', 'processing_type_id')) {
            Schema::table('third_party_price_lists', function (Blueprint $table) {
                $table->dropConstrainedForeignId('processing_type_id');
            });
        }

        Schema::table('third_party_price_lists', function (Blueprint $table) {
            try {
                $table->unique([
                    'principal_customer_id',
                    'product_id',
                    'processing_type',
                    'valid_from',
                ], 'tp_price_lists_unique');
            } catch (Throwable $e) {
                // already exists
            }

            try {
                $table->dropIndex('tpl_principal_customer_id_idx');
            } catch (Throwable $e) {
                // ignore
            }

            try {
                $table->dropIndex('tpl_product_id_idx');
            } catch (Throwable $e) {
                // ignore
            }
        });

        Schema::dropIfExists('processing_types');
    }
};
