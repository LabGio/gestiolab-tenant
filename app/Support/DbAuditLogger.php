<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\PlatformAccount;
use App\Models\Worker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

class DbAuditLogger
{
    /**
     * Stores pre-change state for updates/deletes so we can log old/new.
     *
     * @var array<int, array<string, mixed>>
     */
    protected static array $before = [];

    protected static bool $inAudit = false;

    public static function boot(): void
    {
        if (!config('audit.enabled', true)) {
            return;
        }

        self::registerModelEventListeners();

        // IMPORTANT: DB::listen happens inside the same connection execution path and can
        // disturb LAST_INSERT_ID() before Eloquent reads it (insertGetId).
        // This breaks seeders/migrations (FK issues + wrong model ids).
        if (app()->runningInConsole()) {
            return;
        }

        if (config('audit.log_queries', false)) {
            self::registerQueryListener();
        }
    }

    protected static function registerModelEventListeners(): void
    {
        Event::listen('eloquent.creating: *', function (string $event, array $data): void {
            $model = $data[0] ?? null;
            if ($model instanceof Model) {
                self::rememberBefore($model, $model->getDirty());
            }
        });

        Event::listen('eloquent.updating: *', function (string $event, array $data): void {
            $model = $data[0] ?? null;
            if ($model instanceof Model) {
                self::rememberBefore($model, $model->getDirty());
            }
        });

        Event::listen('eloquent.deleting: *', function (string $event, array $data): void {
            $model = $data[0] ?? null;
            if ($model instanceof Model) {
                // Snapshot current attributes before delete.
                self::$before[spl_object_id($model)] = $model->getAttributes();
            }
        });

        Event::listen('eloquent.created: *', function (string $event, array $data): void {
            $model = $data[0] ?? null;
            if ($model instanceof Model) {
                self::logModelChange('created', $model);
            }
        });

        Event::listen('eloquent.updated: *', function (string $event, array $data): void {
            $model = $data[0] ?? null;
            if ($model instanceof Model) {
                self::logModelChange('updated', $model);
            }
        });

        Event::listen('eloquent.deleted: *', function (string $event, array $data): void {
            $model = $data[0] ?? null;
            if ($model instanceof Model) {
                self::logModelChange('deleted', $model);
            }
        });

        Event::listen('eloquent.restored: *', function (string $event, array $data): void {
            $model = $data[0] ?? null;
            if ($model instanceof Model) {
                self::logModelChange('restored', $model);
            }
        });
    }

    protected static function registerQueryListener(): void
    {
        DB::listen(function (QueryExecuted $query): void {
            if (self::$inAudit) {
                return;
            }

            // Skip obvious reads.
            $sql = ltrim($query->sql);
            if ($sql === '') {
                return;
            }

            // Avoid logging the audit table itself (prevents recursive loops).
            if (str_contains(strtolower($sql), 'audit_logs')) {
                return;
            }

            $verb = strtolower(strtok($sql, " \n\t"));
            $writeVerbs = [
                'insert', 'update', 'delete', 'replace',
                'create', 'alter', 'drop', 'truncate',
            ];

            if (!in_array($verb, $writeVerbs, true)) {
                return;
            }

            // IMPORTANT: writing audit logs must not disturb LAST_INSERT_ID() on the same DB connection,
            // otherwise Eloquent insertGetId() can capture the audit row id instead of the model id.
            $connection = DB::connection($query->connectionName);
            $driver = $connection->getDriverName();
            $previousLastInsertId = null;
            if ($driver === 'mysql') {
                try {
                    $previousLastInsertId = $connection->getPdo()->lastInsertId();
                } catch (\Throwable) {
                    $previousLastInsertId = null;
                }
            }

            self::withAuditSuppressed(function () use ($query): void {
                self::logger()->info('db.query', [
                    'when' => now()->toISOString(),
                    'actor' => self::actorContext(),
                    'request' => self::requestContext(),
                    'db' => [
                        'connection' => $query->connectionName,
                        'time_ms' => $query->time,
                        // Keep SQL with placeholders to avoid leaking PII.
                        'sql' => $query->sql,
                        'bindings_count' => is_array($query->bindings) ? count($query->bindings) : 0,
                    ],
                ]);
            });

            if ($driver === 'mysql' && $previousLastInsertId !== null && $previousLastInsertId !== '') {
                // SELECT LAST_INSERT_ID(expr) sets the session value.
                $connection->statement('SELECT LAST_INSERT_ID(?)', [$previousLastInsertId]);
            }
        });
    }

    /**
     * @param array<string, mixed> $dirty
     */
    protected static function rememberBefore(Model $model, array $dirty): void
    {
        $id = spl_object_id($model);
        $before = [];

        foreach (array_keys($dirty) as $key) {
            $before[$key] = $model->getOriginal($key);
        }

        self::$before[$id] = $before;
    }

    protected static function logModelChange(string $action, Model $model): void
    {
        if (self::shouldIgnoreModel($model)) {
            return;
        }

        if (self::$inAudit) {
            return;
        }

        $id = spl_object_id($model);
        $before = self::$before[$id] ?? null;
        unset(self::$before[$id]);

        $context = [
            'when' => now()->toISOString(),
            'actor' => self::actorContext(),
            'request' => self::requestContext(),
            'model' => [
                'type' => $model::class,
                'table' => $model->getTable(),
                'id' => $model->getKey(),
            ],
        ];

        if ($action === 'updated') {
            $changes = $model->getChanges();
            $diff = [];

            foreach ($changes as $key => $newValue) {
                $diff[$key] = [
                    'old' => is_array($before) ? ($before[$key] ?? null) : null,
                    'new' => $newValue,
                ];
            }

            $context['changes'] = self::maskAttributes($model, $diff);
        }

        if ($action === 'created' && config('audit.log_model_attributes_on_create', false)) {
            $context['attributes'] = self::maskAttributes($model, $model->getAttributes());
        }

        if ($action === 'deleted' && config('audit.log_model_attributes_on_delete', false)) {
            $attrs = is_array($before) ? $before : $model->getAttributes();
            $context['attributes'] = self::maskAttributes($model, $attrs);
        }

        self::withAuditSuppressed(function () use ($action, $context): void {
            self::logger()->info('db.model.' . $action, $context);
        });
    }

    protected static function withAuditSuppressed(callable $callback): void
    {
        $prev = self::$inAudit;
        self::$inAudit = true;

        try {
            $callback();
        } finally {
            self::$inAudit = $prev;
        }
    }

    protected static function shouldIgnoreModel(Model $model): bool
    {
        $ignored = config('audit.ignored_models', []);

        return in_array($model::class, $ignored, true);
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    protected static function maskAttributes(Model $model, array $attributes): array
    {
        $hidden = method_exists($model, 'getHidden') ? $model->getHidden() : [];
        $maskKeys = array_unique(array_merge($hidden, config('audit.mask_keys', [])));

        $masked = $attributes;

        foreach ($maskKeys as $key) {
            if (array_key_exists($key, $masked)) {
                $masked[$key] = '[hidden]';
            }
        }

        // Also mask nested diff format: ['field' => ['old' => ..., 'new' => ...]]
        foreach ($maskKeys as $key) {
            if (isset($masked[$key]) && is_array($masked[$key]) && array_key_exists('new', $masked[$key])) {
                $masked[$key]['old'] = '[hidden]';
                $masked[$key]['new'] = '[hidden]';
            }
        }

        return $masked;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function actorContext(): array
    {
        $user = null;
        try {
            $user = Auth::user();
        } catch (\Throwable) {
            $user = null;
        }

        if ($user) {
            return [
                'type' => match (true) {
                    $user instanceof PlatformAccount => 'platform',
                    $user instanceof Worker => 'worker',
                    $user instanceof Agent => 'agent',
                    default => 'user',
                },
                'id' => $user->getAuthIdentifier(),
                'email' => $user->email ?? null,
            ];
        }

        if (app()->runningInConsole()) {
            $argv = $_SERVER['argv'] ?? [];

            return [
                'type' => 'console',
                'command' => is_array($argv) ? implode(' ', $argv) : null,
            ];
        }

        return [
            'type' => 'guest',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function requestContext(): array
    {
        try {
            $request = request();
        } catch (\Throwable) {
            return [
                'type' => 'none',
            ];
        }

        if (!$request) {
            return [
                'type' => 'none',
            ];
        }

        return [
            'type' => app()->runningInConsole() ? 'console' : 'http',
            'ip' => $request->ip(),
            'method' => $request->method(),
            'url' => $request->fullUrl(),
            'user_agent' => $request->userAgent(),
            'request_id' => $request->headers->get('X-Request-Id'),
        ];
    }

    protected static function logger()
    {
        return Log::channel(config('audit.channel', 'audit'));
    }
}
