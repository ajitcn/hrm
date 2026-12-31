<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

// Keep the framework examples' runner separate from the application dependencies.
$loader = dirname(__DIR__) . '/tmp/hrm-phpunit-10/vendor/autoload.php';
if (! is_file($loader)) {
    fwrite(STDERR, "Install the isolated PHPUnit runner described in tests/README.md.\n");
    exit(1);
}

require $loader;
// Some Windows ACLs report is_readable() as false even when require succeeds.
require __DIR__ . '/phpunit-bootstrap.php';
exit((new PHPUnit\TextUI\Application())->run([
    'phpunit',
    '--no-configuration',
    '--do-not-cache-result',
    '--fail-on-empty-test-suite',
    'tests/database',
    'tests/session',
    'tests/unit',
]));
