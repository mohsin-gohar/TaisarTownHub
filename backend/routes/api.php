<?php

/*
|--------------------------------------------------------------------------
| API entry point — legacy + versioned registrations
|--------------------------------------------------------------------------
| The shared definitions (routes/api_definitions.php) are registered twice:
|
|   /api/*     — legacy contract. The current frontend ships against this;
|                kept working verbatim during the /api/v1 migration.
|   /api/v1/*  — versioned contract for the OpenAPI-documented public surface.
|
| Both use the same controllers, middleware and throttle rules, so behaviour
| is identical and v1 can be adopted incrementally.
|
| Prefix handling (two supported Hostinger layouts), driven by
| config('app.api_prefix') — NOT env():
|
|   1. Front controller served from /api/index.php (main domain).
|      APP_API_PREFIX is empty, so the routes below register at /health and
|      /v1/health; the webserver maps /api/health to /health. The explicit
|      /api and /api/v1 aliases are also registered so a root-served request
|      works too.
|
|   2. Front controller served from the domain root (api.* subdomain).
|      APP_API_PREFIX=api, so the routes below register at /api/* and
|      /api/v1/* directly. No root aliases and never /api/api/* duplicates.
|
| config('app.api_prefix') is read after the config repository is loaded, so
| it works with .env, with config:cache and with route:cache.
*/

use Illuminate\Support\Facades\Route;

$definitions = __DIR__ . '/api_definitions.php';
$apiPrefix = trim((string) config('app.api_prefix', ''), '/');

if ($apiPrefix === 'api') {
    // Root-served front controller: everything lives under /api.
    Route::prefix('api')->group(function () use ($definitions): void {
        require $definitions;

        Route::prefix('v1')->group(function () use ($definitions): void {
            require $definitions;
        });
    });
} else {
    // /api/index.php front controller: direct routes plus documented aliases.
    require $definitions;

    Route::prefix('v1')->group(function () use ($definitions): void {
        require $definitions;
    });

    Route::prefix('api')->group(function () use ($definitions): void {
        require $definitions;

        Route::prefix('v1')->group(function () use ($definitions): void {
            require $definitions;
        });
    });
}
