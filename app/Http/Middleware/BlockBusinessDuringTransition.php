<?php

namespace App\Http\Middleware;

use App\Support\TenantTransitionLock;
use App\Support\LocalBrowserTest;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpFoundation\Response;

class BlockBusinessDuringTransition
{
    private const LOCAL_BLOCKED_ROUTES = [
        'fatturapa.send', 'fatturapa.credit-notes.send', 'fatturapa.json-test',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->is('up', 'login', 'wo/login', 'sa/login', 'company-logo/*')) {
            return $next($request);
        }

        if ($request->isMethod('POST') && $request->is('logout', 'wo/logout', 'sa/logout', 'platform/logout')) {
            return $next($request);
        }

        if ($this->localBrowserTestAllowed($request)) {
            return $next($request);
        }

        abort(503, TenantTransitionLock::MESSAGE);
    }

    private function localBrowserTestAllowed(Request $request): bool
    {
        $connection = config('database.default');
        $database = config('local_browser_test.database');
        if (!app()->environment('local')
            || config('local_browser_test.enabled') !== true
            || !is_string($database) || $database === ''
            || config("database.connections.$connection.driver") !== 'mysql'
            || !in_array(config("database.connections.$connection.host"), ['127.0.0.1', 'localhost', '::1'], true)
            || config("database.connections.$connection.url")
            || config("database.connections.$connection.database") !== $database
            || !LocalBrowserTest::mailIsSafe()
            || !in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            || $request->headers->has('Forwarded')
            || $request->headers->has('X-Forwarded-For')
            || $request->headers->has('X-Forwarded-Host')) {
            return false;
        }

        if (DB::connection()->getDatabaseName() !== $database) {
            return false;
        }

        try {
            $route = app('router')->getRoutes()->match($request);
        } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
            return true;
        }

        $name = $route->getName() ?? '';

        return !str_starts_with($name, 'cron.')
            && !in_array($name, self::LOCAL_BLOCKED_ROUTES, true);
    }
}
