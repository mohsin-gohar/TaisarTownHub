<?php

/*
|--------------------------------------------------------------------------
| API entry point — legacy + versioned registrations
|--------------------------------------------------------------------------
| The shared definitions (routes/api_definitions.php) are registered twice:
|
|   /api/*     — legacy contract. The current frontend ships against this;
|                kept working verbatim during the /api/v1 migration.
|   /api/v1/*  — versioned contract (route names prefixed v1.) for the
|                OpenAPI-documented public surface.
|
| Both use the same controllers, middleware and throttle rules, so behaviour
| is identical and v1 can be adopted incrementally.
|
| Prefix handling (two supported Hostinger layouts):
|
|   1. Front controller served from /api/index.php (main domain).
|      The webserver path already carries /api, so bootstrap's `apiPrefix`
|      is empty (`APP_API_PREFIX` unset/""), and the routes below register
|      at /health and /v1/health; the web server maps /api/health to
|      /health. The conditional block also registers the documented
|      /api/* and /api/v1/* aliases so a root-served deployment works too.
|
|   2. Front controller served from the domain root (api.* subdomain).
|      Set `APP_API_PREFIX=api`; the routes register at /api/* and
|      /api/v1/* directly and the conditional alias block is skipped, so no
|      /api/api/* duplicates are ever created.
*/

use Illuminate\Support\Facades\Route;

require __DIR__ . '/api_definitions.php';

// NOTE: no route-name prefix on the v1 group — Laravel's name-group prefix
// would stamp unnamed routes with the bare prefix string ("v1."), creating
// hundreds of duplicate names. This API is path-based; names are unused.
Route::prefix('v1')->group(function (): void {
    require __DIR__ . '/api_definitions.php';
});

// Root-served deployments (apiPrefix empty) additionally expose the explicit
// /api and /api/v1 contract. When APP_API_PREFIX=api the routes above already
// carry /api, so registering this block would produce /api/api/* duplicates —
// never do that.
if (trim((string) env('APP_API_PREFIX', ''), '/') === '') {
    Route::prefix('api')->group(function (): void {
        require __DIR__ . '/api_definitions.php';

        Route::prefix('v1')->group(function (): void {
            require __DIR__ . '/api_definitions.php';
        });
    });
}
