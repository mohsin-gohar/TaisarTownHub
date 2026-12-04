<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\EnterpriseTestCase;

/** Zero-trust abuse protection: auth + global rate limiting + no weakening. */
class RateLimitingSecurityTest extends EnterpriseTestCase
{
    public function test_auth_rate_limiting_returns_429_without_disabling_security(): void
    {
        $this->app['cache']->flush();
        // `api.auth` is 10/min for login/register/password/MFA.
        $last = null;
        for ($i = 0; $i < 12; $i++) {
            $last = $this->postJson('/api/auth/login', [
                'email' => 'nobody@example.test',
                'password' => 'wrong-password',
            ]);
        }
        $last->assertStatus(429);
        // Security remains enabled; no production flags changed.
        $this->assertFalse((bool) config('app.debug'));
    }
}
