<?php

declare(strict_types=1);

// Build the public release marker from deployable code only. Never include .env or writable data.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
chdir($root);
if (in_array('--icons', $argv, true)) {
    // Package the existing crowned NR mark from the left of the 890 x 279 wordmark.
    $logo = imagecreatefrompng('public/images/logo.png');
    if (imagesx($logo) !== 890 || imagesy($logo) !== 279) {
        throw new RuntimeException('Check the logo bounds before rebuilding the icons.');
    }
    foreach (['icon-192' => 192, 'icon-512' => 512, 'apple-touch-icon' => 180, 'maskable-512' => 512] as $name => $size) {
        $canvas = imagecreatetruecolor($size, $size);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 16, 58, 55));
        $width = (int) round($size * ($name === 'maskable-512' ? 0.56 : 0.74));
        $offset = intdiv($size - $width, 2);
        imagecopyresampled($canvas, $logo, $offset, $offset, 23, 51, $width, $width, 180, 180);
        imagepng($canvas, "public/icons/$name.png", 9);
    }
}
$files = ['composer.lock'];
foreach (['app', 'public'] as $directory) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());
        if ($file->isFile() && ! $file->isLink() && $path !== 'public/hrm-release.json'
            && preg_match('/\.(?:php|js|css|html|webmanifest|png|ico|htaccess)$/', $path)) {
            $files[] = $path;
        }
    }
}
sort($files, SORT_STRING);
$hash = hash_init('sha256');
$modules = [];
foreach ($files as $path) {
    $content = file_get_contents($path);
    if ($content === false) {
        throw new RuntimeException("Cannot read $path");
    }
    if (! preg_match('/\.(png|ico)$/', $path)) {
        $content = str_replace("\r\n", "\n", $content);
    }
    hash_update($hash, $path . "\0" . hash('sha256', $content));
    if (preg_match('/^public\/(hrm[\w-]*\.js)$/', $path, $match)) {
        $modules[] = $match[1];
    }
}
$version = substr(hash_final($hash), 0, 24);
$json = json_encode(compact('version', 'modules'), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
$target = 'public/hrm-release.json';
if (in_array('--check', $argv, true)) {
    if (! is_file($target) || str_replace("\r\n", "\n", file_get_contents($target)) !== $json) {
        throw new RuntimeException('Run php tools/build-pwa.php before deploying.');
    }
} elseif (file_put_contents($target, $json, LOCK_EX) !== strlen($json)) {
    throw new RuntimeException('Cannot write release marker.');
}
echo "New Roots MyHr release $version\n";
