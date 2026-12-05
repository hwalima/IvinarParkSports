<?php

/*
| Front controller for cPanel hosting, where the subdomain's document root
| (public_html/sports) is fixed and the app lives outside it. The deploy
| script writes the app folder in place of __ARENA_APP_DIR__.
*/

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appDir = '__ARENA_APP_DIR__';

if (file_exists($maintenance = $appDir.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appDir.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appDir.'/bootstrap/app.php';

// Built assets and the storage link are served from this folder.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
