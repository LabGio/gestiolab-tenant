<?php

use App\Models\PlatformAccount;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('Il vincolo sui ruoli degli account richiede MySQL.');
        }

        $types = implode(', ', array_map(
            fn (string $class): string => '0x'.bin2hex($class),
            [User::class, PlatformAccount::class],
        ));

        DB::statement("ALTER TABLE `model_has_roles`
            ADD COLUMN `single_role_account_id` BIGINT UNSIGNED
                GENERATED ALWAYS AS (IF(BINARY `model_type` IN ({$types}), `model_id`, NULL)) STORED,
            ADD UNIQUE KEY `single_role_per_account` (`model_type`, `single_role_account_id`)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `model_has_roles`
            DROP INDEX `single_role_per_account`, DROP COLUMN `single_role_account_id`');
    }
};
