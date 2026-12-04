<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Route-registration contract for the two supported Hostinger layouts.
 *
 * Regression guard for the defect where APP_API_PREFIX was read with env()
 * inside bootstrap/app.php (evaluated before .env is loaded) and again inside
 * routes/api.php (evaluated after). A .env-only APP_API_PREFIX=api made the
 * two reads disagree, so /api/* and /api/v1/* were never registered.
 *
 * The prefix is now resolved once in config/app.php (config('app.api_prefix'))
 * and consumed by routes/api.php after the config is loaded.
 *
 * The authoritative PHPUnit profile sets APP_API_PREFIX=api, so this test
 * asserts the subdomain layout: only /api and /api/v1 routes, never
 * /api/api/* duplicates and no root-level duplicates.
 */
class ApiPrefixRouteRegistrationTest extends TestCase
{
    /** @return \Illuminate\Support\Collection<int,string> */
    private function uris()
    {
        return collect(app('router')->getRoutes()->getRoutes())
            ->map(fn ($route) => $route->uri());
    }

    public function test_api_prefix_is_resolved_from_config(): void
    {
        $this->assertSame('api', config('app.api_prefix'));
    }

    public function test_api_and_versioned_routes_are_registered_exactly_once(): void
    {
        $uris = $this->uris();

        $this->assertSame(1, $uris->filter(fn ($uri) => $uri === 'api/health')->count());
        $this->assertSame(1, $uris->filter(fn ($uri) => $uri === 'api/v1/health')->count());

        $this->assertTrue($uris->contains('api/auth/login'));
        $this->assertTrue($uris->contains('api/v1/auth/login'));
    }

    public function test_no_duplicate_api_prefix_is_registered(): void
    {
        $duplicates = $this->uris()->filter(fn ($uri) => str_starts_with($uri, 'api/api/'));

        $this->assertCount(0, $duplicates, 'Found duplicated /api/api/* routes.');
    }

    public function test_root_level_routes_are_not_registered_in_subdomain_layout(): void
    {
        $uris = $this->uris();

        $this->assertFalse($uris->contains('health'));
        $this->assertFalse($uris->contains('auth/login'));
        $this->assertFalse($uris->contains('v1/health'));
    }
}
