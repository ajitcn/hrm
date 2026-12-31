<?php

declare(strict_types=1);

use App\Modules\Access\Authentication\ExpiringEmail2FA;
use CodeIgniter\Boot;
use Config\Paths;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

// Local console bootstrap only. No database, mail delivery or HTTP requests.
define('FCPATH', dirname(__DIR__) . '/public/');
define('ENVIRONMENT', 'production');
require dirname(__DIR__) . '/app/Config/Paths.php';
$paths = new Paths();
require $paths->systemDirectory . '/Boot.php';
Boot::bootConsole($paths);

$cookie = config('Cookie');
$auth = config('Auth');
$filters = config('Filters');
$checks = [
    'debug disabled' => ! CI_DEBUG && ! ini_get('display_errors'),
    'HTTPS' => config('App')->forceGlobalSecureRequests && in_array('forcehttps', $filters->required['before'], true),
    'cookies' => $cookie->secure && $cookie->httponly && in_array($cookie->samesite, ['Strict', 'Lax'], true),
    'explicit routes' => ! config('Routing')->autoRoute,
    'email verification' => ($auth->actions['login'] ?? null) === ExpiringEmail2FA::class,
    'invitation only' => ! $auth->allowRegistration,
    'monthly login only' => ! $auth->sessionConfig['allowRemembering'],
    'CSRF' => config('Security')->csrfProtection === 'session' && config('Security')->regenerate
        && ($filters->globals['before']['csrf']['except'] ?? null) === ['billing/webhooks/stripe'],
    'log permissions' => (config('Logger')->handlers[CodeIgniter\Log\Handlers\FileHandler::class]['filePermissions'] & 0007) === 0,
];
foreach ($checks as $label => $passed) {
    if (! $passed) {
        fwrite(STDERR, "Failed production configuration check for {$label}.\n");
        exit(1);
    }
}
echo "Passed production-mode configuration checks in the local CLI.\n";
