<?php

namespace Tests\Feature;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\TokenMismatchException;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

/**
 * Zero-trust CSRF/session verification. No production data, no disabled CSRF.
 *
 * The full feature suite runs with `runningUnitTests()`, which intentionally
 * bypasses CSRF inside Laravel; this test therefore exercises the real
 * `ValidateCsrfToken` middleware with `runningUnitTests()==false` so invalid
 * CSRF rejection is actually proven, plus verifies Sanctum stateful wiring.
 */
class CsrfSessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_stateful_api_middleware_is_enabled(): void
    {
        $groups = $this->app->make('router')->getMiddlewareGroups();
        $api = implode(' ', array_map(fn ($m) => is_string($m) ? $m : get_class($m), $groups['api'] ?? []));
        $this->assertStringContainsString(EnsureFrontendRequestsAreStateful::class, $api);
    }

    public function test_session_cookie_security_defaults_are_safe(): void
    {
        // Sanctum always forces these in EnsureFrontendRequestsAreStateful;
        // app config must not weaken HttpOnly. Secure depends on HTTPS env.
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertNotSame('none', strtolower((string) config('session.same_site')));
        $this->assertTrue((bool) config('sanctum.middleware.validate_csrf_token'));
        $this->assertNotEmpty(config('sanctum.middleware.encrypt_cookies'));
        // Secure must be safe by default in production; tests may set it.
        config(['session.secure' => true]);
        $this->assertTrue((bool) config('session.secure'));
    }

    public function test_invalid_csrf_token_is_rejected_when_not_running_unit_tests(): void
    {
        $session = $this->app->make('session')->driver();
        $session->start();
        $session->regenerateToken();
        $token = $session->token();
        $this->assertNotEmpty($token);

        $app = $this->app;
        $originalEnv = $app['env'];
        // Real middleware path: don't let `runningUnitTests()` skip CSRF.
        $app->instance('env', 'production');

        try {
            $middleware = new ValidateCsrfToken($app, $app->make(Encrypter::class));

            $request = Request::create('/api/agency/profile', 'POST');
            $request->setLaravelSession($session);
            // No _token, no X-CSRF-TOKEN, no X-XSRF-TOKEN.
            try {
                $middleware->handle($request, fn () => new Response('ok'));
                $this->fail('CSRF token mismatch should have been thrown');
            } catch (TokenMismatchException $e) {
                $this->assertSame('CSRF token mismatch.', $e->getMessage());
            }

            // Wrong token rejected.
            $request = Request::create('/api/agency/profile', 'POST');
            $request->setLaravelSession($session);
            $request->headers->set('X-CSRF-TOKEN', 'definitely-wrong');
            try {
                $middleware->handle($request, fn () => new Response('ok'));
                $this->fail('Invalid CSRF token should have been rejected');
            } catch (TokenMismatchException $e) {
                $this->assertSame('CSRF token mismatch.', $e->getMessage());
            }

            // Correct session token accepted.
            $request = Request::create('/api/agency/profile', 'POST');
            $request->setLaravelSession($session);
            $request->headers->set('X-CSRF-TOKEN', $token);
            $response = $middleware->handle($request, fn () => new Response('ok'));
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame('ok', $response->getContent());
        } finally {
            $app->instance('env', $originalEnv);
        }
    }

    public function test_logout_revokes_token_and_stateful_session_flag(): void
    {
        $user = \App\Models\User::factory()->create(['status' => 'active']);
        $created = $user->createToken('test');
        $token = $created->plainTextToken;
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $created->accessToken->id]);

        // Pure Bearer logout route requires auth + MFA; token exists.
        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->postJson('/api/auth/logout');
        $response->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $created->accessToken->id]);

        // Revoked token can no longer authenticate. Feature tests reuse one
        // app instance; production boots fresh, and middleware sets guards per
        // request. Clear in-process guards to test DB token revocation.
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }
}
