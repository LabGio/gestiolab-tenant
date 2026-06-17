<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CronController extends Controller
{
    public function schedule(Request $request, Kernel $kernel): Response
    {
        $this->authorizeRequest($request);

        return $this->runSingleCommand($kernel, 'schedule:run', [
            '--no-interaction' => true,
        ]);
    }

    public function queueWorker(Request $request, Kernel $kernel): Response
    {
        $this->authorizeRequest($request);

        $connection = (string) env('CRON_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database'));
        $queue = (string) env('CRON_QUEUE_NAME', env('DB_QUEUE', env('REDIS_QUEUE', 'default')));
        $sleep = max(1, (int) env('CRON_QUEUE_SLEEP', 1));
        $tries = max(1, (int) env('CRON_QUEUE_TRIES', 3));
        $timeout = max(1, (int) env('CRON_QUEUE_TIMEOUT', 120));
        $maxTime = max(1, (int) env('CRON_QUEUE_MAX_TIME', 55));
        $memory = max(64, (int) env('CRON_QUEUE_MEMORY', 256));

        $parameters = [
            'connection' => $connection,
            '--queue' => $queue,
            '--stop-when-empty' => true,
            '--sleep' => $sleep,
            '--tries' => $tries,
            '--timeout' => $timeout,
            '--max-time' => $maxTime,
            '--memory' => $memory,
            '--no-interaction' => true,
        ];

        if (filter_var((string) env('CRON_QUEUE_FORCE', '1'), FILTER_VALIDATE_BOOL)) {
            $parameters['--force'] = true;
        }

        return $this->runSingleCommand($kernel, 'queue:work', $parameters);
    }

    public function fatturapa(Request $request, Kernel $kernel): Response
    {
        $this->authorizeRequest($request);

        $output = [];
        $exitCode = 0;
        $limit = max(1, (int) env('FATTURAPA_POOL_URI_DOWNLOAD_LIMIT', 50));

        $commands = [
            ['fatturapa:poll', []],
            ['fatturapa:pool-download-files', [
                '--limit' => $limit,
                '--pending-only' => 1,
                '--only-passive' => 1,
                '--sync' => 1,
            ]],
        ];

        foreach ($commands as [$command, $parameters]) {
            $code = (int) $kernel->call($command, $parameters);
            $commandOutput = trim((string) $kernel->output());

            $output[] = "==== {$command} ====";
            if ($commandOutput !== '') {
                $output[] = $commandOutput;
            }

            if ($code !== 0 && $exitCode === 0) {
                $exitCode = $code;
            }
        }

        return $this->plainTextResponse(implode("\n", array_filter($output)) . "\n", $exitCode === 0 ? 200 : 500);
    }

    private function authorizeRequest(Request $request): void
    {
        $configuredToken = (string) config('cron.token', '');
        abort_if($configuredToken === '', 503, 'CRON_HTTP_TOKEN non configurato.');
        abort_unless($this->isHttpsRequest($request), 403, 'HTTPS richiesto.');

        $providedToken = (string) ($request->headers->get('X-Cron-Token') ?? $request->query('token', ''));
        abort_unless(hash_equals($configuredToken, $providedToken), 403, 'Token cron non valido.');
    }

    private function isHttpsRequest(Request $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }

        return strtolower((string) $request->headers->get('X-Forwarded-Proto', '')) === 'https';
    }

    private function runSingleCommand(Kernel $kernel, string $command, array $parameters): Response
    {
        $exitCode = (int) $kernel->call($command, $parameters);
        $output = trim((string) $kernel->output());

        if ($output !== '') {
            $output .= "\n";
        }

        return $this->plainTextResponse($output, $exitCode === 0 ? 200 : 500);
    }

    private function plainTextResponse(string $body, int $status): Response
    {
        return response($body, $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
