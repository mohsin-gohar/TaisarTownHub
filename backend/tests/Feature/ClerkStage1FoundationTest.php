<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ClerkIdentityResolver;
use App\Support\ClerkJwtVerifier;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class ClerkStage1FoundationTest extends EnterpriseTestCase
{
    public function test_migration_adds_clerk_identity_columns_and_link_table(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'clerk_user_id'));
        $this->assertTrue(Schema::hasColumn('users', 'clerk_linked_at'));
        $this->assertTrue(Schema::hasTable('clerk_identity_links'));
    }

    public function test_jwt_verifier_accepts_valid_token_and_rejects_invalid_claims(): void
    {
        [$privateKey, $jwks] = $this->makeKeySet('kid-1');
        $this->configureClerk($jwks);

        $token = JWT::encode([
            'sub' => 'user_123',
            'iss' => 'https://clerk.example.test',
            'azp' => 'https://app.example.test',
            'exp' => time() + 300,
            'iat' => time() - 10,
            'email' => 'person@example.test',
        ], $privateKey, 'RS256', 'kid-1');

        $verified = app(ClerkJwtVerifier::class)->verify($token);
        $this->assertSame('user_123', $verified['sub']);
        $this->assertSame('https://clerk.example.test', $verified['claims']['iss']);

        $this->expectException(\RuntimeException::class);
        JWT::$leeway = 0;
        $badIssuer = JWT::encode([
            'sub' => 'user_123',
            'iss' => 'https://evil.example.test',
            'azp' => 'https://app.example.test',
            'exp' => time() + 300,
        ], $privateKey, 'RS256', 'kid-1');
        app(ClerkJwtVerifier::class)->verify($badIssuer);
    }

    public function test_jwt_verifier_rejects_authorized_party_mismatch(): void
    {
        [$privateKey, $jwks] = $this->makeKeySet('kid-2');
        $this->configureClerk($jwks);

        $token = JWT::encode([
            'sub' => 'user_123',
            'iss' => 'https://clerk.example.test',
            'azp' => 'https://other.example.test',
            'exp' => time() + 300,
        ], $privateKey, 'RS256', 'kid-2');

        $this->expectException(\RuntimeException::class);
        app(ClerkJwtVerifier::class)->verify($token);
    }

    public function test_identity_resolver_returns_only_already_linked_user(): void
    {
        $user = $this->makeUser('admin');
        $user->forceFill(['clerk_user_id' => 'user_linked', 'clerk_linked_at' => now()])->save();

        $resolved = app(ClerkIdentityResolver::class)->resolve('user_linked', ['email' => $user->email]);
        $this->assertNotNull($resolved);
        $this->assertSame($user->id, $resolved->id);
    }

    public function test_identity_resolver_does_not_auto_merge_by_email_and_records_pending_review(): void
    {
        $user = $this->makeUser('admin', ['email' => 'match@example.test']);
        $resolver = app(ClerkIdentityResolver::class);

        $resolved = $resolver->resolve('user_unlinked', ['email' => 'match@example.test', 'iss' => 'https://clerk.example.test']);

        $this->assertNull($resolved);
        $this->assertDatabaseHas('clerk_identity_links', [
            'clerk_user_id' => 'user_unlinked',
            'local_user_id' => $user->id,
            'status' => 'pending_review',
            'reason' => 'email_match_requires_admin_review',
        ]);
        $this->assertNull($user->fresh()->clerk_user_id);
    }

    public function test_identity_resolver_records_conflict_when_email_matches_user_linked_to_different_clerk_id(): void
    {
        $user = $this->makeUser('admin', ['email' => 'taken@example.test']);
        $user->forceFill(['clerk_user_id' => 'clerk_other', 'clerk_linked_at' => now()])->save();

        $resolved = app(ClerkIdentityResolver::class)->resolve('clerk_new', ['email' => 'taken@example.test']);

        $this->assertNull($resolved);
        $this->assertDatabaseHas('clerk_identity_links', [
            'clerk_user_id' => 'clerk_new',
            'local_user_id' => $user->id,
            'status' => 'conflict',
            'reason' => 'email_match_already_linked_to_different_clerk_user',
        ]);
        $this->assertSame('clerk_other', $user->fresh()->clerk_user_id);
    }

    public function test_identity_resolver_is_idempotent_for_same_audit_event(): void
    {
        $user = $this->makeUser('admin', ['email' => 'idem@example.test']);
        $resolver = app(ClerkIdentityResolver::class);

        $resolver->resolve('user_idem', ['email' => 'idem@example.test']);
        $resolver->resolve('user_idem', ['email' => 'idem@example.test']);

        $this->assertSame(1, \DB::table('clerk_identity_links')
            ->where('clerk_user_id', 'user_idem')
            ->where('status', 'pending_review')
            ->count());
        $this->assertNull($user->fresh()->clerk_user_id);
    }

    public function test_middleware_authenticates_linked_clerk_user_and_falls_back_to_sanctum(): void
    {
        [$privateKey, $jwks] = $this->makeKeySet('kid-3');
        $this->configureClerk($jwks);

        $user = $this->makeUser('admin');
        $user->forceFill(['clerk_user_id' => 'user_mw', 'clerk_linked_at' => now()])->save();

        $token = JWT::encode([
            'sub' => 'user_mw',
            'iss' => 'https://clerk.example.test',
            'azp' => 'https://app.example.test',
            'exp' => time() + 300,
        ], $privateKey, 'RS256', 'kid-3');

        $request = \Illuminate\Http\Request::create('/api/test-clerk', 'GET');
        $request->headers->set('Authorization', 'Bearer ' . $token);
        $this->app->instance('request', $request);

        $middleware = app(\App\Http\Middleware\AuthenticateClerkOrSanctum::class);
        $response = $middleware->handle($request, function ($req) {
            return response()->json([
                'id' => $req->user()->id,
                'provider' => $req->attributes->get('auth_provider'),
            ]);
        });

        $this->assertSame(200, $response->getStatusCode());
        $payload = $response->getData(true);
        $this->assertSame($user->id, $payload['id']);
        $this->assertSame('clerk', $payload['provider']);

        // Sanctum fallback still works for existing token flow.
        config(['clerk.enabled' => false]);
        $this->app['auth']->forgetGuards();
        $sanctumUser = $this->makeUser('admin');
        $sanctumToken = $sanctumUser->createToken('test')->plainTextToken;
        $sanctumRequest = \Illuminate\Http\Request::create('/api/test-sanctum', 'GET');
        $sanctumRequest->headers->set('Authorization', 'Bearer ' . $sanctumToken);
        $this->app->instance('request', $sanctumRequest);

        $sanctumResponse = $middleware->handle($sanctumRequest, function ($req) {
            return response()->json([
                'id' => $req->user()->id,
                'provider' => $req->attributes->get('auth_provider'),
            ]);
        });
        $this->assertSame(200, $sanctumResponse->getStatusCode());
        $this->assertSame($sanctumUser->id, $sanctumResponse->getData(true)['id']);
        $this->assertSame('sanctum', $sanctumResponse->getData(true)['provider']);
    }

    public function test_middleware_rejects_unlinked_clerk_identity(): void
    {
        [$privateKey, $jwks] = $this->makeKeySet('kid-4');
        $this->configureClerk($jwks);

        $token = JWT::encode([
            'sub' => 'user_unknown',
            'iss' => 'https://clerk.example.test',
            'azp' => 'https://app.example.test',
            'exp' => time() + 300,
            'email' => 'unknown@example.test',
        ], $privateKey, 'RS256', 'kid-4');

        $request = \Illuminate\Http\Request::create('/api/test-clerk', 'GET');
        $request->headers->set('Authorization', 'Bearer ' . $token);
        $middleware = app(\App\Http\Middleware\AuthenticateClerkOrSanctum::class);

        $this->expectException(\Illuminate\Auth\AuthenticationException::class);
        $middleware->handle($request, fn () => response()->noContent());
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function makeKeySet(string $kid): array
    {
        // Static test-only RSA key pair (do not use outside tests).
        $privateKey = base64_decode('LS0tLS1CRUdJTiBQUklWQVRFIEtFWS0tLS0tCk1JSUV2Z0lCQURBTkJna3Foa2lHOXcwQkFRRUZBQVNDQktnd2dnU2tBZ0VBQW9JQkFRQ292UnNYaW00cDF5NXYKSitaWW5aWXZDZzdFakVHWVh3NC95SVhndmd3ak9kaFpNSG5veEdTY1V4QlVlWHNQeEhzSnFTYzBMdEMva2xaNgpuOVJHR2RSS2dyN1YwSVVMVlQ2YWJqSjNoN2h2NnZ3ZnlGRHprRmxsS1RQTmVaS2ZJMjR1ZS8yejVRL0ZnT21sCm14TVlxY1Rlc3ZhSk1PbHJOTERmLyt3YnRHOUxYb3BHd04vRFgrbnp5SG5zaTRBZWo1Q0x1dllTbzZaeTBsR0gKK1NnUzNmQXhvSFlhVmhkQmpRemJiMWNqOXBEYmp2T1V5RE13dnRHYlArbmg4MGVZaDBzQ2NTOVhEekhvd0ErUgpZR3Z2b2x6NnVXM2R0TE1WS1pid255Ylc2WG1CMHNCdmpPVjFMRzFEa0lJY2VDa2ROMDZ0bTBVRy9aczVlcFFVCnZheENqNEQzQWdNQkFBRUNnZ0VBS0dZQ0Z2dy9ETWhtWnhsejVqSndjdm1pK0g2bDg3K0tUMDRJYzNxOHVEQlEKc21YUFFpSEcvc0JLVUJjM2xkcFNKTWw1Ujk2UGZ0WWYyMExwMVJDNUNVL05OYTZ6TTdmb2dadXhmSG1qZURRWAp3ZG81TzE4TGNCTlJ3amVCbVpVbmUzeVhESnRpVDhSaDdCSzVHellHR3RWWS9oYVdRK0w5Rjl3VFlMeXR5cXJIClY4TG1CcDJ4aVM2ci94NHdrSUVYem5QZURJMVBVdDJ0ODlFZEpKTEp3S0E2Q3pBdldhT1RoeFhWV0owVEl4ZjkKWFFMR1B6ZzlQTUhyVStsblVqTTdydGRQYmJZR2lEaXRlWE5CMmx6T3JkL3ZqbzkwbFpuNzJsTTVRTGd2TUxwcgpZZ3M3c2ozb0FaSWZObHUxNnFabndaOFBNWjcyWHl2MnJDby85eWZxQVFLQmdRRGtGM2h4cGN4VXlQdHhoQlJWCk1QOFhReE1rdE5Xc1FISDIyeFJ0UnBTeHlibkpvNkRKbkt4cHV6Uy9NOWdJUFdINitDblA2Ykt0dldmaGF0azMKLzRRRkltY0JQRGlTRnpyMWJwQTdQMEJkaUJGS2I0QzlibjRsWUZjeStCZTgwVEhuYXBQU2UrZGw2QWhQL0d1TQpFVXNIQXlIZHRkYkcvdHBGWXR6RzhReFc5d0tCZ1FDOVlvU2xkMHJjanVLMm54SWZSb1hLUmhNb2ZqbmJyd2trCllJa05qa3ZNelR6VmFMcnNZNzBYU0Q3RFpUdmx6VHhvQ2dsOHhWQnAyQ0dBTjJUTWhjYWE4NkJ6V1JFY25NcnAKMHNvaDFPa3NCT1piN0Y4UUkzVmYyeXNmSmdGYkN1QlVkc0dPYlJlcTFRWXArZEswZEI0Sk1XcGEvdXNoWGZQQgprQkRRQlJtbUFRS0JnUURRSXFheXRnT2wzcHlyOGtXSGs2VkMrZDhQSU1EV1pSeFprWUtyVUx2QkhINGZoT1BrCjljWFMyWlNCWVhLaDJqbDloVlRLTjh2bmhLMjFZZ1lEZG5ObktBUnNlU0o2RlI2azlaWkJxaTgyNmtJMDlWaTYKQTRpeTNKM1ZrZFEvWlhtdlhXNjBwSUg4V09hMDduYkpJc0tmREhtcjBoSENGcTdnb0Iwc29LdU04d0tCZ0MvUgpCeExNR3QrelIvUzZGeFpFZFJWTU9od1lPcjJINVRRRkY3V1BmdjMzdCt0ZUpRdjRaczdSRTkrNzJMSzk3Z21LCnR6aUVqVGdjTk9FdG0wcTBZQi9SY1dxT1MyN0ErODZyeFJOanNYZkd5Tzdlc0dYZnZndjB4MTkyOWhLcG5WaFcKSDZxNVNxZDhYN0VMZmJMSU9xa3hpOXZyenl3K2o0UUl2dVgyMDdJQkFvR0JBTmNPVGdxL2RybkxyaHFhM3phdwpUNnJKWmtRM3o5YlkwK09zbFpwUCtaQlh2SVNGa0JpRUVmY01IR2VkaStsbE4wR0c1U2JKTXFHNlNmWmE5emdhClNmSmtMOFRRQ1lPR2hDeHRnNlRoNStnd2F0Y0F6TkR3RU8yVEt6c2NEMS81aVZ1VDRoQ3pXUStnclRkYlBteTAKU2ZnL2RqV0JwVE90WGMvVzFVQnNxRks2Ci0tLS0tRU5EIFBSSVZBVEUgS0VZLS0tLS0K');

        $jwks = [
            'keys' => [[
                'kty' => 'RSA',
                'kid' => $kid,
                'use' => 'sig',
                'alg' => 'RS256',
                'n' => 'qL0bF4puKdcubyfmWJ2WLwoOxIxBmF8OP8iF4L4MIznYWTB56MRknFMQVHl7D8R7CaknNC7Qv5JWep_URhnUSoK-1dCFC1U-mm4yd4e4b-r8H8hQ85BZZSkzzXmSnyNuLnv9s-UPxYDppZsTGKnE3rL2iTDpazSw3__sG7RvS16KRsDfw1_p88h57IuAHo-Qi7r2EqOmctJRh_koEt3wMaB2GlYXQY0M229XI_aQ247zlMgzML7Rmz_p4fNHmIdLAnEvVw8x6MAPkWBr76Jc-rlt3bSzFSmW8J8m1ul5gdLAb4zldSxtQ5CCHHgpHTdOrZtFBv2bOXqUFL2sQo-A9w',
                'e' => 'AQAB',
            ]],
        ];

        return [$privateKey, $jwks];
    }

    /**
     * @param array<string, mixed> $jwks
     */
    private function configureClerk(array $jwks): void
    {
        Cache::flush();
        config([
            'clerk.enabled' => true,
            'clerk.issuer' => 'https://clerk.example.test',
            'clerk.jwks_url' => 'https://clerk.example.test/.well-known/jwks.json',
            'clerk.authorized_parties' => ['https://app.example.test'],
            'clerk.jwks_cache_ttl' => 3600,
            'clerk.clock_skew_seconds' => 60,
        ]);

        Http::fake([
            'https://clerk.example.test/.well-known/jwks.json' => Http::response($jwks, 200),
        ]);
    }
}
