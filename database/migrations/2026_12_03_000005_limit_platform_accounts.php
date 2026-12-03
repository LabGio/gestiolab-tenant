<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `platform_accounts`
            ADD COLUMN `singleton_key` TINYINT GENERATED ALWAYS AS (1) STORED,
            ADD UNIQUE KEY `single_platform_account` (`singleton_key`)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `platform_accounts`
            DROP INDEX `single_platform_account`, DROP COLUMN `singleton_key`');
    }
};
