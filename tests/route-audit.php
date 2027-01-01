<?php

declare(strict_types=1);

// Inspect registered handlers without dispatching requests or opening any employee data.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

define('FCPATH', dirname(__DIR__) . '/public/');
define('ENVIRONMENT', 'development');
require dirname(__DIR__) . '/app/Config/Paths.php';
$paths = new Config\Paths();
require $paths->systemDirectory . '/Boot.php';
CodeIgniter\Boot::bootConsole($paths);

$public = [
    'GET forgot-password', 'POST forgot-password', 'GET reset-password', 'POST reset-password',
    'GET login', 'GET invitation', 'GET auth/a/show',
    'POST login', 'POST invitation', 'POST auth/a/handle', 'POST auth/a/verify',
    'POST billing/webhooks/stripe',
];
$routes = service('routes')->loadRoutes();
foreach ([
    'POST login' => 'login',
    'POST forgot-password' => 'recover',
    'POST reset-password' => 'reset',
    'POST invitation' => 'invite',
    'GET auth/a/show' => 'show',
    'POST auth/a/handle' => 'send',
    'POST auth/a/verify' => 'verify',
    'POST account/password' => 'password',
    'POST account/email' => 'email',
] as $route => $action) {
    [$verb, $path] = explode(' ', $route);
    if (! in_array('auth-rate:' . $action, $routes->getFiltersForRoute($path, $verb), true)) {
        throw new RuntimeException("Missing authentication limit on $route");
    }
}
$count = 0;
foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $verb) {
    foreach ($routes->getRoutes($verb) as $path => $handler) {
        $key = $verb . ' ' . $path;
        $filters = $routes->getFiltersForRoute($path, $verb);
        if (! in_array($key, $public, true) && ! in_array('session', $filters, true)) {
            throw new RuntimeException("Missing session filter on $key");
        }
        if (! is_string($handler)) {
            throw new RuntimeException("Check non-controller route $key");
        }
        [$class, $method] = explode('::', explode('/', $handler)[0]) + [1 => 'index'];
        if (! method_exists($class, $method) || ! (new ReflectionMethod($class, $method))->isPublic()) {
            throw new RuntimeException("Invalid target for $key");
        }
        $count++;
    }
}

$fileCount = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APPPATH)) as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }

    token_get_all(file_get_contents($file->getPathname()), TOKEN_PARSE);
    $fileCount++;
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen(APPPATH)));
    if (preg_match('~^Modules/[^/]+/(Controllers|Models|Services|Filters)/~', $relative)) {
        $class = 'App\\' . str_replace('/', '\\', substr($relative, 0, -4));
        if (! class_exists($class) && ! trait_exists($class) && ! interface_exists($class)) {
            throw new RuntimeException("Cannot load $class");
        }
    }
}
echo "Passed $count route target and access checks. Parsed $fileCount PHP files.\n";
