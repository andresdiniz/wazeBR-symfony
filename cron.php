<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/vendor/autoload.php';

$console = __DIR__ . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'console';

if (!is_file($console)) {
    fwrite(STDERR, sprintf("Symfony console not found: %s%s", $console, PHP_EOL));
    exit(1);
}

$arguments = array_slice($_SERVER['argv'] ?? [], 1);

if ($arguments === []) {
    $arguments = ['list'];
}

$command = implode(' ', array_map('escapeshellarg', [PHP_BINARY, $console, ...$arguments]));

passthru($command, $exitCode);
exit($exitCode);
