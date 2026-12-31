<?php

declare(strict_types=1);

use Composer\InstalledVersions;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$lock = json_decode(file_get_contents($root . '/composer.lock'), true, 512, JSON_THROW_ON_ERROR);
$errors = 0;

// A lock-only audit cannot establish what the deployment artifact actually loads.
foreach ($lock['packages'] as $package) {
    $name = $package['name'];
    $reference = $package['source']['reference'] ?? $package['dist']['reference'] ?? null;
    if (! InstalledVersions::isInstalled($name, false)
        || InstalledVersions::getPrettyVersion($name) !== $package['version']
        || InstalledVersions::getReference($name) !== $reference
    ) {
        fwrite(STDERR, "Production dependency mismatch for {$name}. Expected {$package['version']} from composer.lock.\n");
        $errors++;
    }
}

if ($errors > 0) {
    exit(1);
}
echo "Installed production package versions and references match composer.lock.\n";
