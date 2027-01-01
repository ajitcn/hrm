<?php

declare(strict_types=1);

// Only report configuration status. Never print key material, tokens or account details.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

define('FCPATH', dirname(__DIR__) . '/public/');
define('ENVIRONMENT', 'production');
require dirname(__DIR__) . '/app/Config/Paths.php';
$paths = new Config\Paths();
require $paths->systemDirectory . '/Boot.php';
CodeIgniter\Boot::bootConsole($paths);

$cookie = config('Cookie');
$keyReady = strlen(config('Encryption')->key) >= 32;
echo 'Cookie prefix: ', $cookie->prefix === '' ? 'none' : 'configured', PHP_EOL;
echo 'Monthly verification key: ', $keyReady ? 'configured' : 'missing or shorter than 32 bytes', PHP_EOL;
echo 'Next sign-in cutoff: ', (new DateTimeImmutable('@' . App\Modules\Access\Services\MonthlyLogin::deadline()))
    ->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('Y-m-d H:i T'), PHP_EOL;
exit($keyReady ? 0 : 1);
