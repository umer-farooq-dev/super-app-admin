<?php

use Valet\Drivers\BasicValetDriver;

/**
 * Serve this project from its own root instead of public/.
 *
 * Herd would otherwise pick LaravelValetDriver, because artisan and
 * public/index.php both exist, and serve public/. This project also ships a
 * front controller at the root (the shared-hosting layout), which is what we
 * want served. A LocalValetDriver.php in the site root is queued before every
 * built-in driver, so this wins.
 *
 * Moving the document root up one level puts .env, config/ and vendor/ inside
 * the served tree, so everything that isn't meant to be fetched over HTTP is
 * blocked below and handed to Laravel, which 404s it.
 */
class LocalValetDriver extends BasicValetDriver
{
    /** Path prefixes never served as raw files. */
    protected array $blockedPrefixes = [
        '/app', '/bootstrap', '/config', '/database', '/installation',
        '/Modules', '/node_modules', '/packages', '/resources', '/routes',
        '/scripts', '/tests', '/vendor',
        '/storage/framework', '/storage/logs', '/storage/app/private',
    ];

    /** Exact paths never served as raw files. */
    protected array $blockedFiles = [
        '/artisan', '/composer.json', '/composer.lock', '/composer.phar',
        '/package.json', '/package-lock.json', '/phpunit.xml', '/server.php',
        '/modules_statuses.json', '/vite-module-loader.js',
        '/i18next-parser.config.mjs',
    ];

    public function serves(string $sitePath, string $siteName, string $uri): bool
    {
        return true;
    }

    public function beforeLoading(string $sitePath, string $siteName, string $uri): void
    {
        if (isset($_SERVER['HTTP_X_FORWARDED_HOST'])) {
            $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_X_FORWARDED_HOST'];
        }

        // Keep Herd's dump/debug injection working.
        if (\function_exists('herd_inject_cb') && class_exists('\Herd\HerdDumper\HerdInjector')) {
            \Herd\HerdDumper\HerdInjector::create($sitePath)->inject();
        }
    }

    public function isStaticFile(string $sitePath, string $siteName, string $uri)/*: string|false */
    {
        if ($this->isBlocked($uri)) {
            return false;
        }

        // Only ever served out of storage/app/public, in either URL shape:
        // the app's own /storage/app/public/x, and Laravel's symlink /storage/x.
        if (strpos($uri, '/storage/') === 0) {
            $storagePath = strpos($uri, '/storage/app/public/') === 0
                ? $sitePath.$uri
                : $sitePath.'/storage/app/public'.substr($uri, 8);

            return $this->isActualFile($storagePath) ? $storagePath : false;
        }

        // Root first, then public/ — asset() URLs still resolve either way.
        foreach ([$sitePath.$uri, $sitePath.'/public'.$uri] as $candidate) {
            if ($this->isActualFile($candidate)) {
                return $candidate;
            }
        }

        return false;
    }

    public function frontControllerPath(string $sitePath, string $siteName, string $uri): ?string
    {
        $frontController = $sitePath.'/index.php';

        $_SERVER['SCRIPT_FILENAME'] = $frontController;
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['DOCUMENT_ROOT'] = $sitePath;

        return $frontController;
    }

    /**
     * Anything under a dot-path, a source directory or a project manifest.
     */
    protected function isBlocked(string $uri): bool
    {
        if (preg_match('#(^|/)\.#', $uri)) {
            return true;
        }

        $path = rtrim($uri, '/');

        if (in_array($path, $this->blockedFiles, true)) {
            return true;
        }

        foreach ($this->blockedPrefixes as $prefix) {
            if ($path === $prefix || strpos($path, $prefix.'/') === 0) {
                return true;
            }
        }

        return false;
    }
}
