<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('FCPATH', dirname(__DIR__) . '/public/');
define('ENVIRONMENT', 'production');
require dirname(__DIR__) . '/app/Config/Paths.php';
$paths = new Config\Paths();
require $paths->systemDirectory . '/Boot.php';
CodeIgniter\Boot::bootConsole($paths);

$config = config('Exceptions');
$collect = new ReflectionMethod(CodeIgniter\Debug\BaseExceptionHandler::class, 'collectVars');
$failure = static fn (array $data): Throwable => new RuntimeException('Original error');

foreach ([1, 0, 1] as $omit) {
    ini_set('zend.exception_ignore_args', (string) $omit);
    $cause = $failure(['password' => 'synthetic-secret', 'label' => 'example']);
    $error = new RuntimeException('Wrapper', 0, $cause);
    foreach ([$cause, $error] as $exception) {
        $handler = $config->handler(500, $exception);
        $vars = $collect->invoke($handler, $exception, 500);
        $frame = $vars['trace'][0];
        if ($vars['message'] !== $exception->getMessage()
            || array_key_exists('args', $frame) !== ($omit === 0)
            || (!$omit && ($frame['args'][0]['label'] ?? null) !== 'example')
            || str_contains(serialize($frame), 'synthetic-secret')) {
            throw new RuntimeException('Trace handling failed');
        }
    }
}

echo "Exception trace checks passed.\n";
