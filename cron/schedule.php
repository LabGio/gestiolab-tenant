<?php

declare(strict_types=1);

$writeError = static function (string $message): void {
    if (defined('STDERR')) {
        fwrite(STDERR, $message);
        return;
    }

    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
    }

    echo $message;
};

if (PHP_SAPI !== 'cli') {
    $writeError("CLI only\n");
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
    if (substr($output, -1) !== "\n") {
        echo "\n";
    }
}

exit($exitCode);
