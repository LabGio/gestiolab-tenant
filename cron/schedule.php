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

$exitCode = (int) $kernel->call('schedule:run', [
    '--no-interaction' => true,
]);

$output = trim((string) $kernel->output());
if ($output !== '') {
    echo $output;
    if (!str_ends_with($output, "\n")) {
        echo "\n";
    }
}

exit($exitCode);
