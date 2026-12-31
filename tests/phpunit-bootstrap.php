<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

chdir(dirname(__DIR__));
require 'vendor/codeigniter4/framework/system/Test/bootstrap.php';

// Refuse external connections before DatabaseTestTrait can run migrations.
$config = config('Database');
if (ENVIRONMENT !== 'testing'
    || $config->defaultGroup !== 'tests'
    || $config->tests['DBDriver'] !== 'SQLite3'
    || $config->tests['database'] !== ':memory:'
    || $config->tests['DSN'] !== ''
    || $config->tests['failover'] !== []
) {
    throw new RuntimeException('PHPUnit requires the disposable SQLite memory database.');
}
