<?php

namespace App\Logging;

use App\Services\TenantContext;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;

class DatabaseAuditHandler extends AbstractProcessingHandler
{
    public function __construct(int|string|Level $level = Level::Info, bool $bubble = true)
    {
        parent::__construct($level, $bubble);
    }

    protected function write(LogRecord $record): void
    {
        if (app()->runningInConsole()) {
            $argv = $_SERVER['argv'] ?? [];
            if (is_array($argv) && in_array('--pretend', $argv, true)) {
                return;
            }
        }

        try {
            $auditConnectionName = config('audit.db_connection');
            $connection = $auditConnectionName ? DB::connection($auditConnectionName) : DB::connection();
            $driver = $connection->getDriverName();
            $previousLastInsertId = null;

            // Writing to audit_logs must not disturb the caller's LAST_INSERT_ID()
            // (otherwise Eloquent insertGetId() can capture the audit row id).
            if ($driver === 'mysql') {
                try {
                    $previousLastInsertId = $connection->getPdo()->lastInsertId();
                } catch (\Throwable) {
                    $previousLastInsertId = null;
                }
            }

            $tenantId = null;
            try {
                $tenantId = app(TenantContext::class)->current()->getKey();
            } catch (\Throwable) {
                $tenantId = null;
            }

            $base = [
                'tenant_id' => $tenantId,
                'created_at' => $record->datetime->format('Y-m-d H:i:s'),
                'level' => $record->level->getName(),
                'message' => (string) $record->message,
                'channel' => $record->channel,
                'context' => $record->context ? json_encode($record->context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ];

            $schemaConnectionName = $auditConnectionName ?: config('database.default');
            $schema = Schema::connection($schemaConnectionName);

            if ($schema->hasTable('audit_logs') && $schema->hasColumn('audit_logs', 'actor_type')) {
                $actor = is_array($record->context) ? ($record->context['actor'] ?? null) : null;
                $model = is_array($record->context) ? ($record->context['model'] ?? null) : null;
                $req = is_array($record->context) ? ($record->context['request'] ?? null) : null;

                $extended = $base + [
                    'actor_type' => is_array($actor) ? ($actor['type'] ?? null) : null,
                    'actor_id' => is_array($actor) ? ($actor['id'] ?? null) : null,
                    'actor_email' => is_array($actor) ? ($actor['email'] ?? null) : null,
                    'model_type' => is_array($model) ? ($model['type'] ?? null) : null,
                    'model_id' => is_array($model) ? ($model['id'] ?? null) : null,
                    'ip' => is_array($req) ? ($req['ip'] ?? null) : null,
                    'request_id' => is_array($req) ? ($req['request_id'] ?? null) : null,
                ];

                $connection->table('audit_logs')->insert($extended);

                if ($driver === 'mysql' && $previousLastInsertId !== null && $previousLastInsertId !== '') {
                    $connection->statement('SELECT LAST_INSERT_ID(?)', [$previousLastInsertId]);
                }

                return;
            }

            $connection->table('audit_logs')->insert($base);

            if ($driver === 'mysql' && $previousLastInsertId !== null && $previousLastInsertId !== '') {
                $connection->statement('SELECT LAST_INSERT_ID(?)', [$previousLastInsertId]);
            }
        } catch (\Throwable) {
            // Never break the app if audit logging fails (missing table, DB down, etc.).
        }
    }
}
