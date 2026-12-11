<?php

/*
|--------------------------------------------------------------------------
| Serve rewritten static files under PHP's built-in server
|--------------------------------------------------------------------------
|
| When running `php -S localhost:8000` from the public/ directory, requests
| for /public/assets/... and /storage/app/public/... don't map to real files
| inside public/. This block intercepts them before Laravel boots, keeping
| the dev-server command simple: cd public && php -S localhost:8000
|
| On Apache/Nginx this block is never reached — the web server handles
| static files before PHP sees them.
|
*/

if (PHP_SAPI === 'cli-server') {
    $uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    $projectRoot = dirname(__DIR__);

    // /storage/app/public/... → {project}/storage/app/public/...
    if (strpos($uri, '/storage/app/public/') === 0) {
        $file = $projectRoot.$uri;
        if (is_file($file)) {
            return serveStaticFile($file);
        }
    }

    // /storage/X → {project}/storage/app/public/X (Laravel symlink shorthand)
    if (strpos($uri, '/storage/') === 0 && strpos($uri, '/storage/app/') !== 0) {
        $file = $projectRoot.'/storage/app/public'.substr($uri, 8);
        if (is_file($file)) {
            return serveStaticFile($file);
        }
    }

    // /public/assets/X → {public}/assets/X (strip /public prefix)
    if (strpos($uri, '/public/') === 0) {
        $file = __DIR__.substr($uri, 7);
        if (is_file($file)) {
            return serveStaticFile($file);
        }
    }
}

function serveStaticFile(string $file): void
{
    $mimeMap = [
        'css' => 'text/css', 'js' => 'application/javascript', 'json' => 'application/json',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'webp' => 'image/webp',
        'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
        'ttf' => 'font/ttf', 'eot' => 'application/vnd.ms-fontobject',
        'mp3' => 'audio/mpeg', 'mp4' => 'video/mp4', 'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv', 'xml' => 'application/xml', 'map' => 'application/json',
    ];

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    header('Content-Type: '.($mimeMap[$ext] ?? 'application/octet-stream'));
    header('Content-Length: '.filesize($file));
    readfile($file);
    exit;
}

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
|--------------------------------------------------------------------------
| Check If The Application Is Under Maintenance
|--------------------------------------------------------------------------
|
| If the application is in maintenance / demo mode via the "down" command
| we will load this file so that any pre-rendered content can be shown
| instead of starting the framework, which could cause an exception.
|
*/

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

/*
|--------------------------------------------------------------------------
| Register The Auto Loader
|--------------------------------------------------------------------------
|
| Composer provides a convenient, automatically generated class loader for
| this application. We just need to utilize it! We'll simply require it
| into the script here so we don't need to manually load our classes.
|
*/

require __DIR__.'/../vendor/autoload.php';

/*
|--------------------------------------------------------------------------
| Run The Application
|--------------------------------------------------------------------------
|
| Once we have the application, we can handle the incoming request using
| the application's HTTP kernel. Then, we will send the response back
| to this client's browser, allowing them to enjoy our application.
|
*/
// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
