<?php

namespace Tests\Feature;

use App\Models\ClerkIdentityLink;
use App\Models\User;
use App\Support\ClerkIdentityResolver;
use App\Support\Permissions;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\EnterpriseTestCase;

/**
 * End-to-end coverage for additive Clerk authentication.
 *
 * No live Clerk tenant is required: JWKS is faked and tokens are signed with a
 * throwaway RSA key generated per test. These tests assert the security
 * boundary (signature, issuer, expiry, audience/azp, account state, identity
 * linking) rather than Clerk's hosted UI.
 */
class ClerkAuthTest extends EnterpriseTestCase
{
    private const ISSUER = 'https://clerk.example.test';
    private const JWKS_URL = 'https://clerk.example.test/.well-known/jwks.json';
    private const AZP = 'https://app.example.test';

    /**
     * Throwaway RSA key used only by this test. Keeping it static avoids a
     * dependency on the runner's openssl.cnf, which is missing on some local
     * Windows PHP builds (CI Ubuntu is fine either way).
     */
    private const TEST_PRIVATE_KEY = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIIEvQIBADANBgkqhkiG9w0BAQEFAASCBKcwggSjAgEAAoIBAQC98K9Rgo31WxwF
R486uG0RU5JtjNB51YAlrzPSV4SkEWPeeoujhc75nHtJCxlWqSJvMmEPGPWK2G/Y
7/rwuGLR6Ic9SGNEYhsSU3MPvmFx7CEEN/89f+i1o2J6L4gAVj7Az3n6DPjcPzMI
+0kehQqf4MkWMX56bcGmEjmR7EU3eFYlkdX1ggD7ihUHFqLhZet/KpKndf6H61Nk
wEgoEAmLGJ/IwxXYYqh73Xke8wnIhopFeXp4J6UYm6BkRtrLf3W6KUictPIpjNjh
GlA2AcL4UAaV/NUYOFL4eT1A88gN8BvFj/dAYdekJ2jDg/M/ZweXUniUvh3M2MQV
Qt2Pufe3AgMBAAECggEADhwlofv9WLc6dyfwO2/85jcbnxjBWfOiz+nagysuNtP1
486dtfmYPRHDVNNGwBnTbYhEDo+Pmg9nC6oULbK84JQSC9rnSOqy0SMy3n4JliFw
+HPCecqZOnkXNTV3uHKvuboP+SPijtYBEA8+yM4gUm0r8wKdPzINGy2qai0vnSWq
EAp/ea6BhnDfiiLf89GxXKriMeW7L/AS1QGxm1XJwrqIIyppxZxkyh6p1/Y/eXke
5z0fg3bmh9iZjWDSiO/CGRnqAm+owdY7pvVTegqUIWJqXHwFZN4KpSX8rSebWtUk
/UGJ3D7aX+15XcOVldIq4njPa54xFbLh2XnIwgzmyQKBgQDnPJeEjT6nPY1OvlQ4
QFhgLolRVBxjZdQ+O6ulI+6SN2lAumMdFjihTR7viLYuA70ZaKf4M5IA67jbMrfi
FX6FMNQKB71xF+p2Ispky7aQHhJcrdbGCbd+hOb6HyyCtH26AMcGAEUhx/by9RO/
xc+/MeG8ohDgamBPn56C7kgjuQKBgQDSR/B77/sJxCvWWQnRyWBaUKSuKFCVZIqR
HtoUaOKZIwfL6zG6ckgwidIFdzWADWzZTLam6eItD+ElQ4WrPiAelIhSrSwhKGc7
Acb4g+zNod6bbO0/1Uvg0yJFEe+gtyZNxCBNhL95eus4I/DTrIEU/TXzvgJO7UPR
Hj39MxCO7wKBgQDhjIuqgm9Lh9Furl3N5I2Pe7T7fFSYa7oD3gZF9W9+dcgXl/aX
Z5ZjV6tGMA6rgYAQ6bF1ey/97++G98i/IQIg/ojFI9mYF6DeDH9oo//2QS7d8b7d
upqeMRpvfLrY3x8HsDxxURAdrEPnpj/WPieusgQjD93wWDKLWAGwaqY5GQKBgBAe
s7DMlNIK19F2wenzJg/GXtl6/bJ2Iqk9VDp8T+KtbMuVHBrO5/nQlukUWmWWoeGG
n/nrtAsATKIuqvCVsqClgk3UOK3SCxfa6wXiFyUsY4RGtWlPUKHLjbT9ywDnCWis
wE0w//ywD5geKTgQ4VRalOg6iLLEPY6qYtYmM/7BAoGANeQPFHrMZlLuUcIlLq+/
NPLlaHQVBqdeO1FO8ZcV3UcMumTJPG9QUw2nEj689mifsB5fj5XjSplQEO/1DDG3
G5AEQnoO1VP/xhPuI8i7DSfpNyiSU3pxJhM75rCxRn6o5dhgjEO8+UIdxirgfL3i
swT0ZiLh5OTngw//FZBoxeE=
-----END PRIVATE KEY-----
PEM;

    private string $privateKey = self::TEST_PRIVATE_KEY;
    /** @var array<string,mixed> */
    private array $jwks = [];
    /** @var list<array<string,mixed>> */
    private array $jwksQueue = [];
    /** Simulate a transient Clerk JWKS outage for stale-cache fallback tests. */
    private bool $jwksFails = false;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->jwks = $this->jwksFor('test-kid');
        $this->jwksQueue = [$this->jwks];

        config([
            'clerk.enabled' => true,
            'clerk.allow_production' => true,
            'clerk.issuer' => self::ISSUER,
            'clerk.jwks_url' => self::JWKS_URL,
            'clerk.authorized_parties' => [self::AZP],
            'clerk.audience' => null,
            'clerk.jwks_cache_ttl' => 3600,
            'clerk.clock_skew_seconds' => 0,
        ]);

        Http::preventStrayRequests();
        // Serve queued key sets so a single test can simulate a real rotation
        // (first fetch = old keys, refresh = new keys). Registering a second
        // Http::fake() later does not replace this stub, so the queue lives
        // here instead.
        Http::fake([
            self::JWKS_URL => function () {
                if ($this->jwksFails) {
                    return Http::response('', 503);
                }

                $next = count($this->jwksQueue) > 1
                    ? array_shift($this->jwksQueue)
                    : $this->jwksQueue[0];

                return Http::response($next);
            },
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function jwksFor(string $kid): array
    {
        $resource = openssl_pkey_get_private($this->privateKey);
        $this->assertNotFalse($resource, 'test RSA key could not be loaded');
        $details = openssl_pkey_get_details($resource);
        $this->assertIsArray($details);

        $b64 = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        return [
            'keys' => [[
                'kty' => 'RSA',
                'use' => 'sig',
                'alg' => 'RS256',
                'kid' => $kid,
                'n' => $b64($details['rsa']['n']),
                'e' => $b64($details['rsa']['e']),
            ]],
        ];
    }

    /** @param array<string,mixed> $overrides */
    private function token(array $overrides = [], ?string $privateKey = null, string $kid = 'test-kid'): string
    {
        $now = time();
        $claims = array_merge([
            'sub' => 'user_test_123',
            'iss' => self::ISSUER,
            'azp' => self::AZP,
            'sid' => 'sess_test_123',
            'exp' => $now + 300,
            'iat' => $now,
            'nbf' => $now - 5,
            'email' => 'clerk-user@example.test',
            'email_verified' => true,
        ], $overrides);

        return JWT::encode($claims, $privateKey ?? $this->privateKey, 'RS256', $kid);
    }

    private function authedGet(string $token, string $path = '/api/auth/me')
    {
        return $this->withHeader('Authorization', 'Bearer ' . $token)->getJson($path);
    }

    public function test_valid_clerk_token_authenticates_a_linked_user(): void
    {
        $user = $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
            'clerk_linked_at' => now(),
        ]);

        $response = $this->authedGet($this->token())
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.email', $user->email);

        $this->assertSame('clerk-user@example.test', $response->json('user.email'));
    }

    public function test_clerk_tokens_are_rejected_while_integration_is_disabled(): void
    {
        $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
        ]);
        config(['clerk.enabled' => false]);

        $this->authedGet($this->token())->assertStatus(401);
    }

    public function test_expired_token_is_rejected(): void
    {
        $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
        ]);

        $this->authedGet($this->token(['exp' => time() - 120]))->assertStatus(401);
    }

    public function test_token_without_expiry_is_rejected(): void
    {
        $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
        ]);

        $token = JWT::encode([
            'sub' => 'user_test_123',
            'iss' => self::ISSUER,
            'azp' => self::AZP,
        ], $this->privateKey, 'RS256', 'test-kid');

        $this->authedGet($token)->assertStatus(401);
    }

    public function test_wrong_issuer_is_rejected(): void
    {
        $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
        ]);

        $this->authedGet($this->token(['iss' => 'https://evil.example.test']))->assertStatus(401);
    }

    public function test_authorized_party_mismatch_is_rejected(): void
    {
        $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
        ]);

        $this->authedGet($this->token(['azp' => 'https://evil.example.test']))->assertStatus(401);
    }

    public function test_unlinked_identity_is_rejected_and_recorded_for_review(): void
    {
        // Same email exists locally, but no explicit link: never auto-merge.
        $this->makeUser('operator', ['email' => 'clerk-user@example.test']);

        $this->authedGet($this->token())->assertStatus(401);

        $this->assertDatabaseHas('clerk_identity_links', [
            'clerk_user_id' => 'user_test_123',
            'status' => 'pending_review',
            'reason' => 'email_match_requires_admin_review',
        ]);
    }

    public function test_blocked_account_cannot_authenticate_with_clerk(): void
    {
        $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
            'status' => 'suspended',
        ]);

        $this->authedGet($this->token())->assertStatus(401);
    }

    public function test_unknown_kid_triggers_a_jwks_refresh(): void
    {
        $newJwks = $this->jwksFor('rotated-kid');
        $this->jwksQueue = [$this->jwks, $newJwks];

        $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
        ]);

        $this->authedGet($this->token([], null, 'rotated-kid'))
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        // The refresh must have replaced the cached set with the rotated keys.
        $this->assertSame('rotated-kid', $this->jwksQueue[0]['keys'][0]['kid']);
    }

    public function test_transient_jwks_outage_falls_back_to_stale_keys(): void
    {
        $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
        ]);

        // Prime the live and stale caches with a successful verification.
        $this->authedGet($this->token())->assertStatus(200);

        // Expire the live cache while Clerk's JWKS endpoint is unavailable.
        Cache::forget('clerk:jwks:' . sha1(self::JWKS_URL));
        $this->jwksFails = true;

        $this->authedGet($this->token())->assertStatus(200);
    }

    public function test_configured_audience_must_match(): void
    {
        config(['clerk.audience' => 'taisar-api']);

        $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
        ]);

        $this->authedGet($this->token(['aud' => 'another-api']))->assertStatus(401);
        $this->authedGet($this->token(['aud' => 'taisar-api']))->assertStatus(200);
    }

    public function test_revoked_identity_requires_review_and_admin_link_can_restore_it(): void
    {
        $user = $this->makeUser('operator', [
            'email' => 'clerk-user@example.test',
            'clerk_user_id' => 'user_test_123',
        ]);
        $resolver = app(ClerkIdentityResolver::class);

        $this->assertNotNull($resolver->resolve('user_test_123', []));
        $this->assertTrue($resolver->revoke('user_test_123'));
        $this->assertNull($resolver->resolve('user_test_123', []));
        $this->assertDatabaseHas('clerk_identity_links', [
            'clerk_user_id' => 'user_test_123',
            'status' => 'revoked',
        ]);
        // No stale `linked` row remains after revocation.
        $this->assertDatabaseMissing('clerk_identity_links', [
            'clerk_user_id' => 'user_test_123',
            'status' => 'linked',
        ]);

        // Re-linking is an explicit administrator action.
        $this->assertTrue($resolver->link('user_test_123', $user->id));
        $this->assertNotNull($resolver->resolve('user_test_123', []));
    }

    public function test_clerk_session_mfa_endpoint_rejects_sanctum_authentication(): void
    {
        $user = $this->makeUser('operator');
        \Laravel\Sanctum\Sanctum::actingAs($user);

        $this->postJson('/api/auth/mfa/verify-clerk-session', ['code' => '123456'])
            ->assertStatus(403);
    }

    public function test_super_admin_can_review_and_link_a_pending_identity(): void
    {
        // Platform role grants come from the seeded role row in production.
        $this->makeRole('platform', 'super_admin', Permissions::allKeys());
        $admin = $this->makeUser('super_admin');
        $candidate = $this->makeUser('operator', ['email' => 'clerk-user@example.test']);

        // An unlinked sign-in attempt creates the review record.
        app(ClerkIdentityResolver::class)->resolve('user_test_123', ['email' => 'clerk-user@example.test']);

        \Laravel\Sanctum\Sanctum::actingAs($admin);

        $this->getJson('/api/admin/clerk-identities?status=pending_review')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->postJson('/api/admin/clerk-identities/link', [
            'clerk_user_id' => 'user_test_123',
            'user_id' => $candidate->id,
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->assertSame('user_test_123', $candidate->fresh()->clerk_user_id);
    }

    public function test_operator_cannot_manage_clerk_identities(): void
    {
        $operator = $this->makeUser('operator');
        \Laravel\Sanctum\Sanctum::actingAs($operator);

        $this->getJson('/api/admin/clerk-identities')->assertStatus(403);
        $this->postJson('/api/admin/clerk-identities/revoke', [
            'clerk_user_id' => 'user_test_123',
        ])->assertStatus(403);
    }
}
