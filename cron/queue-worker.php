<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$projectRoot = dirname(__DIR__);
chdir($projectRoot);

require $projectRoot . '/vendor/autoload.php';

$app = require $projectRoot . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);

$connection = (string) (getenv('CRON_QUEUE_CONNECTION') ?: getenv('QUEUE_CONNECTION') ?: 'database');
$queue = (string) (getenv('CRON_QUEUE_NAME') ?: getenv('DB_QUEUE') ?: getenv('REDIS_QUEUE') ?: 'default');
$sleep = max(1, (int) (getenv('CRON_QUEUE_SLEEP') ?: 1));
$tries = max(1, (int) (getenv('CRON_QUEUE_TRIES') ?: 3));
$timeout = max(1, (int) (getenv('CRON_QUEUE_TIMEOUT') ?: 120));
$maxTime = max(1, (int) (getenv('CRON_QUEUE_MAX_TIME') ?: 55));
$memory = max(64, (int) (getenv('CRON_QUEUE_MEMORY') ?: 256));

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

if (filter_var(getenv('CRON_QUEUE_FORCE') ?: '1', FILTER_VALIDATE_BOOL)) {
    $parameters['--force'] = true;
}

$exitCode = (int) $kernel->call('queue:work', $parameters);

$output = trim((string) $kernel->output());
if ($output !== '') {
    echo $output;
    if (!str_ends_with($output, "\n")) {
        echo "\n";
    }
}

exit($exitCode);
