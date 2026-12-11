<?php

/**
 * Laravel - A PHP Framework For Web Artisans
 *
 * @package  Laravel
 * @author   Taylor Otwell <taylor@laravel.com>
 *
 * This router script is used by `php artisan serve`. It serves the project
 * from the root (shared-hosting layout) with the same security blocking
 * that LocalValetDriver.php provides for Herd/Valet.
 */

$uri = urldecode(
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)
);

$blockedPrefixes = [
    '/app', '/bootstrap', '/config', '/database', '/installation',
    '/Modules', '/node_modules', '/packages', '/resources', '/routes',
    '/scripts', '/tests', '/vendor',
    '/storage/framework', '/storage/logs', '/storage/app/private',
];

$blockedFiles = [
    '/artisan', '/composer.json', '/composer.lock', '/composer.phar',
    '/package.json', '/package-lock.json', '/phpunit.xml', '/server.php',
    '/modules_statuses.json', '/vite-module-loader.js',
    '/i18next-parser.config.mjs',
];

$path = rtrim($uri, '/');

// Block dot-paths (.env, .git, etc.)
$isBlocked = (bool) preg_match('#(^|/)\.#', $uri);

// Block sensitive files and directories
if (! $isBlocked && in_array($path, $blockedFiles, true)) {
    $isBlocked = true;
}
if (! $isBlocked) {
    foreach ($blockedPrefixes as $prefix) {
        if ($path === $prefix || strpos($path, $prefix.'/') === 0) {
            $isBlocked = true;
            break;
        }
    }
}

// Serve storage files only from storage/app/public
if (! $isBlocked && strpos($uri, '/storage/') === 0) {
    $storagePath = strpos($uri, '/storage/app/public/') === 0
        ? __DIR__.$uri
        : __DIR__.'/storage/app/public'.substr($uri, 8);

    if (is_file($storagePath)) {
        return false;
    }
}

// Serve static files from root or public/ (only if not blocked)
if (
    ! $isBlocked
    && $uri !== '/'
    && (
        (is_file(__DIR__.$uri))
        || (is_file(__DIR__.'/public'.$uri))
    )
) {
    return false;
}

// Everything else goes through the root front controller
require_once __DIR__.'/index.php';
