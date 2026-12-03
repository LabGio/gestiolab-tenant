<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['users', 'workers', 'agents', 'platform_accounts'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('Il vincolo globale delle email richiede MySQL.');
        }

        $version = DB::selectOne('SELECT VERSION() AS version')->version;
        if (stripos($version, 'mariadb') !== false || version_compare($version, '8.0.16', '<')) {
            throw new RuntimeException('Il vincolo globale delle email richiede MySQL 8.0.16 o successivo.');
        }

        foreach (self::TABLES as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException(
                    'Il vincolo globale delle email richiede archivi account vuoti; la migrazione dei dati esistenti non è prevista in questo blocco.'
                );
            }
        }

        Schema::create('account_email_registry', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('account_type', 32);
            $table->unique(['email', 'account_type'], 'account_email_registry_owner');
        });

        $completed = [];

        try {
            foreach (self::TABLES as $tableName) {
                DB::statement("ALTER TABLE `{$tableName}`
                    ADD COLUMN `account_registry_type` VARCHAR(32) NOT NULL DEFAULT '{$tableName}',
                    ADD COLUMN `normalized_account_email` VARCHAR(255) GENERATED ALWAYS AS (LOWER(TRIM(`email`))) STORED,
                    ADD UNIQUE KEY `account_email_{$tableName}_unique` (`normalized_account_email`),
                    ADD CONSTRAINT `account_email_{$tableName}_type` CHECK (`account_registry_type` = '{$tableName}'),
                    ADD CONSTRAINT `account_email_{$tableName}_foreign`
                        FOREIGN KEY (`normalized_account_email`, `account_registry_type`)
                        REFERENCES `account_email_registry` (`email`, `account_type`)
                        ON UPDATE RESTRICT ON DELETE RESTRICT");
                $completed[] = $tableName;
            }
        } catch (Throwable $exception) {
            $this->dropAccountConstraints(array_reverse($completed));
            Schema::dropIfExists('account_email_registry');
            throw $exception;
        }
    }

    public function down(): void
    {
        $this->dropAccountConstraints(self::TABLES);
        Schema::dropIfExists('account_email_registry');
    }

    private function dropAccountConstraints(array $tables): void
    {
        foreach ($tables as $tableName) {
            DB::statement("ALTER TABLE `{$tableName}`
                DROP FOREIGN KEY `account_email_{$tableName}_foreign`,
                DROP CHECK `account_email_{$tableName}_type`,
                DROP INDEX `account_email_{$tableName}_unique`,
                DROP COLUMN `normalized_account_email`,
                DROP COLUMN `account_registry_type`");
        }
    }
};
