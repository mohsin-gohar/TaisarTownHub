<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

/*
 * HOSTINGER PREMIUM SHARED HOSTING â€” PUBLIC FRONT CONTROLLER
 * ---------------------------------------------------------
 * This is the ONLY Laravel file exposed via api.taisartownhub.com.
 * Extract backend-app.zip to a private directory OUTSIDE public_html,
 * then replace the placeholder below with that directory's ABSOLUTE path
 * (get it from hPanel File Manager path bar / SFTP account details).
 */
$appBase = '/home/u601308294/domains/taisartownhub.com/private_taisar_source/taisartownhub-backend';

if (file_exists($maintenance = $appBase.'/storage/framework/maintenance.php')) {
    require $maintenance;
}
require $appBase.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appBase.'/bootstrap/app.php';
$app->handleRequest(Request::capture());