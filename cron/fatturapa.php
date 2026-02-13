<?php

declare(strict_types=1);

// Single-entry cron runner for shared hosting.
// Runs safe (read-only) FatturaPA workflows: Pool poll + Pool URI file downloads.

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$projectRoot = dirname(__DIR__);
chdir($projectRoot);

require $projectRoot . '/vendor/autoload.php';

$app = require $projectRoot . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);

$exitCode = 0;

$run = static function (string $command, array $params = []) use ($kernel, &$exitCode): void {
    $code = (int) $kernel->call($command, $params);
    $out = (string) $kernel->output();

    echo "\n==== {$command} ====\n";
    if ($out !== '') {
        echo $out;
        if (!str_ends_with($out, "\n")) {
            echo "\n";
        }
    }

    if ($code !== 0) {
        $exitCode = $code;
    }
};

// Make sure config picks up env changes.
$run('config:clear');

// 1) Poll Pool notifications (no sending).
$run('fatturapa:poll');

// 2) Download passive notification files via Pool URI (fallback when PAAL is failing).
$limit = (int) (getenv('FATTURAPA_POOL_URI_DOWNLOAD_LIMIT') ?: 50);
$run('fatturapa:pool-download-files', [
    '--limit' => max(1, $limit),
    '--pending-only' => 1,
    '--only-passive' => 1,
    '--sync' => 1,
]);

exit($exitCode);
