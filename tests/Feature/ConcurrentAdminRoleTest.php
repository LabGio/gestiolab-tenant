<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentAdminRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_concurrent_demotions_preserve_one_active_admin(): void
    {
        $connection = DB::connectUsing('admin_race_fixture', config('database.connections.'.DB::getDefaultConnection()));
        $name = 'admin-race-'.Str::uuid();
        $emails = ["{$name}-a@example.test", "{$name}-b@example.test"];
        $roleIds = [];
        $createdRoles = [];
        $users = [];
        $tenantId = null;
        $processes = [];

        try {
            $connection->beginTransaction();
            foreach (['admin', 'user'] as $name) {
                $role = $connection->table('roles')->where('name', $name)->where('guard_name', 'web')->first();
                if ($role) {
                    $roleIds[$name] = $role->id;
                } else {
                    $roleIds[$name] = $connection->table('roles')->insertGetId(['name' => $name, 'guard_name' => 'web']);
                    $createdRoles[] = $roleIds[$name];
                }
            }
            $tenantId = $connection->table('tenants')->insertGetId(['name' => 'Prova concorrenza', 'status' => Tenant::STATUS_ACTIVE]);
            foreach ($emails as $email) {
                $connection->table('account_email_registry')->insert(['email' => $email, 'account_type' => 'users']);
                $id = $connection->table('users')->insertGetId([
                    'name' => 'Admin test', 'email' => $email, 'password' => 'test',
                    'tenant_id' => $tenantId, 'is_active' => true,
                ]);
                $connection->table('model_has_roles')->insert([
                    'role_id' => $roleIds['admin'], 'model_type' => User::class, 'model_id' => $id,
                ]);
                $users[] = $id;
            }
            $connection->commit();

            $connection->beginTransaction();
            $connection->table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            foreach ($users as $id) {
                $input = new InputStream();
                $process = new Process(
                    [PHP_BINARY, '-r', $this->requestScript(), $connection->getDatabaseName(), (string) $id],
                    base_path(),
                    [
                        'APP_ENV' => 'testing',
                        'DB_DATABASE' => $connection->getDatabaseName(),
                        'AUDIT_ENABLED' => 'false',
                        'AUDIT_LOG_QUERIES' => 'false',
                        'CACHE_STORE' => 'array',
                        'SESSION_DRIVER' => 'array',
                    ],
                    $input,
                    15,
                );
                $process->start();
                $processes[] = [$process, $input];
            }

            $outputs = ['', ''];
            $deadline = microtime(true) + 10;
            while (microtime(true) < $deadline) {
                foreach ($processes as $index => [$process]) {
                    $outputs[$index] .= $process->getIncrementalOutput();
                }
                if (str_contains($outputs[0], "LOCKED\n") && str_contains($outputs[1], "LOCKED\n")) {
                    break;
                }
                usleep(50000);
            }
            foreach ($processes as $index => [$process]) {
                $this->assertStringContainsString("LOCKED\n", $outputs[$index], $process->getErrorOutput());
            }

            $connection->commit();
            foreach ($processes as [, $input]) {
                $input->write("go\n");
                $input->close();
            }
            foreach ($processes as $index => [$process]) {
                $process->wait();
                $outputs[$index] .= $process->getIncrementalOutput();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$outputs[$index]);
            }

            $outcomes = array_map(fn (string $output) => trim(str_replace("LOCKED\n", '', $output)), $outputs);
            sort($outcomes);
            $this->assertSame(['REJECTED', 'SAVED'], $outcomes);
            $this->assertSame(1, $connection->table('model_has_roles')
                ->where('model_type', User::class)->whereIn('model_id', $users)
                ->where('role_id', $roleIds['admin'])->count());
            $this->assertSame(1, $connection->table('model_has_roles')
                ->where('model_type', User::class)->whereIn('model_id', $users)
                ->where('role_id', $roleIds['user'])->count());
            $this->assertSame(2, $connection->table('users')->whereIn('id', $users)->where('is_active', true)->count());
        } finally {
            foreach ($processes as [$process]) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack(0);
            }
            if ($tenantId !== null) {
                $connection->table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', $users)->delete();
                $connection->table('users')->whereIn('id', $users)->delete();
                $connection->table('account_email_registry')->whereIn('email', $emails)->delete();
                $connection->table('tenants')->where('id', $tenantId)->delete();
            }
            foreach ($createdRoles as $id) {
                $connection->table('roles')->where('id', $id)
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('model_has_roles')->whereColumn('role_id', 'roles.id'))
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('role_has_permissions')->whereColumn('role_id', 'roles.id'))
                    ->delete();
            }
            DB::purge('admin_race_fixture');
        }
    }

    private function requestScript(): string
    {
        return <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
if ($db->getDatabaseName() !== $argv[1]) {
    throw new RuntimeException('Database di test inatteso.');
}
$db->statement('SET SESSION innodb_lock_wait_timeout = 1');
$user = App\Models\User::query()->findOrFail((int) $argv[2]);
Illuminate\Support\Facades\Auth::guard('web')->setUser($user);
app(App\Services\TenantContext::class)->resolveForGuard('web');
$request = Illuminate\Http\Request::create('/users/'.$user->id, 'PUT', [
    'name' => $user->name,
    'email' => $user->email,
    'role' => 'user',
]);
$controller = app(App\Http\Controllers\UserController::class);
try {
    $controller->update($request, $user);
    throw new RuntimeException('La modifica non ha atteso il lock aziendale.');
} catch (Illuminate\Database\QueryException $exception) {
    if (($exception->errorInfo[1] ?? null) !== 1205) {
        throw $exception;
    }
}
echo "LOCKED\n";
flush();
if (trim((string) fgets(STDIN)) !== 'go') {
    throw new RuntimeException('Sincronizzazione della prova non riuscita.');
}
try {
    $controller->update($request, $user);
    echo "SAVED\n";
} catch (Illuminate\Validation\ValidationException $exception) {
    if (!isset($exception->errors()['role'])) {
        throw $exception;
    }
    echo "REJECTED\n";
}
PHP;
    }
}
