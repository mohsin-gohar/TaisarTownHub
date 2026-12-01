<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MfaService;
use App\Support\MfaVerification;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class ClerkStage3SecurityTest extends EnterpriseTestCase
{
    public function test_dual_auth_accepts_sanctum_and_linked_clerk_jwt_when_enabled_in_testing(): void
    {
        $sanctumUser = $this->makeUser('admin');
        $sanctumToken = $sanctumUser->createToken('test')->plainTextToken;
        $this->getJson('/api/auth/me', $this->authHeaders($sanctumToken))
            ->assertOk()
            ->assertJsonPath('user.email', $sanctumUser->email);

        [$privateKey, $jwks] = $this->makeKeySet('kid-stage3-1');
        $this->configureClerk($jwks);
        $clerkUser = $this->makeUser('admin', ['email' => 'clerk-linked@example.test']);
        $clerkUser->forceFill(['clerk_user_id' => 'user_clerk_linked', 'clerk_linked_at' => now()])->save();

        $token = $this->clerkJwt($privateKey, 'kid-stage3-1', 'user_clerk_linked', 'sess_linked_1');
        $this->getJson('/api/auth/me', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('user.email', $clerkUser->email)
            ->assertJsonPath('user.id', $clerkUser->id);
    }

    public function test_clerk_jwt_rejects_invalid_signature_expired_wrong_issuer_and_wrong_azp(): void
    {
        [$privateKey, $jwks] = $this->makeKeySet('kid-stage3-2');
        $this->configureClerk($jwks);
        $user = $this->makeUser('admin');
        $user->forceFill(['clerk_user_id' => 'user_claims', 'clerk_linked_at' => now()])->save();

        $wrongIssuer = $this->clerkJwt($privateKey, 'kid-stage3-2', 'user_claims', 'sess_1', ['iss' => 'https://evil.example.test']);
        $this->getJson('/api/auth/me', $this->authHeaders($wrongIssuer))->assertUnauthorized();

        $wrongAzp = $this->clerkJwt($privateKey, 'kid-stage3-2', 'user_claims', 'sess_2', ['azp' => 'https://evil-app.example.test']);
        $this->getJson('/api/auth/me', $this->authHeaders($wrongAzp))->assertUnauthorized();

        $expired = $this->clerkJwt($privateKey, 'kid-stage3-2', 'user_claims', 'sess_3', ['exp' => time() - 3600]);
        $resp = $this->getJson('/api/auth/me', $this->authHeaders($expired));
        $this->assertSame(401, $resp->status(), $resp->getContent());

        // Invalid signature: token signed by different private key but kid matches JWKS key.
        $otherPrivateKey = base64_decode('LS0tLS1CRUdJTiBQUklWQVRFIEtFWS0tLS0tCk1JSUV2Z0lCQURBTkJna3Foa2lHOXcwQkFRRUZBQVNDQktnd2dnU2tBZ0VBQW9JQkFRREV2Yks3ZlRWemViTW0KcTBOMGNONTk3MGY0cDVXaEpqMDRZOExKelZtdWNibU1Cd01URWk5STRyMWZ6YjVwZUVMWkpGcnJ4dXdtZUh3QgpraENIUHh1b1FWUGkyMmVsZGM0YXlMS2lhOTBiajJYQXIxUG9nOG43TVBSZ0lpRGZBejJFcXVjaFdhakJ6R3RvClVRUTNsUGxhc2k1WXVDUDhEcXJ0ZlZBV1loNnUxc0c0T2h3MG5UVEsvMWNLM3ZrQjlZMkpCMW1aR2R3MkthS2QKZyt0K2RZMk5EUkNmMHdReTNDRVAxTG5kNGkxYmFsK2ZMOHUvMlBvMEhMejhBTTJNanpuUENkS3ppR3UzelF1NQpjY0I3a3crQWtTR0NwbWRWRkJLRE80bVcwdHRJV1hGdnFUOGtWNVpwbk5adE94WFpqTUZwTXZFSXFBUmhCRHpKCkhKRkZQQjBSQWdNQkFBRUNnZ0VBVWRHdVhnaWhUUWZFdUlVckJXYlhNTHB0VFB5czNwcmZoTzhBR0JxOWZDMngKZzRsNi90aG1MOEtVRFI2c1hJSjJFb1hyQmZqeFJzSitsOHlkOFJFT3VIZUtvbUtxaFFZc0U3bDVpTkNnNEpCUApPY1h3ZUZjdWpiZDdPZXVYamdkejh4TjhFY09PeWlId1hTNnNPVTFNTWlxOTJZbWk5WFZJSW9JbDUxa2c5NFovCnpUdEh4NkRLUk1pNEs2WGoxREk4QVprTzVJQllQeENFci9Qa2JyUjYxTU56RUR1aE9YcWw2d2dPN2ViYStyaksKVEY0ZHV5Rmkxd2tkUjg5d2NkS25iY1I5Z1RwTEt4eXdIOTJLdWcxWFVUbGRkaVRWOEFvVXB5dFBtTXpyTzZuZApoVjA4RVlmcHMrRjd4bGxMaWFJR2NHMVpYTFJsMUp3TkJUSFFGOEpjdlFLQmdRRGxrVVdNaHRuVTNrd1lhTnlECnN5bElPYlBJakQ0c1ZuUklSWVZRajlRclowYWhMQmFqR2Q2UTE4UjRQL0JWQUE1cEJGd2hIeVFIcVJKUFpQbWEKOXhucFlxaUhTaFUrSzc5SWZhQnlPclA4bGlHd1Zpd1BaWER1VmJsTVc3YVpzemNnejIzYk83Z0pXcjBjUWczdgpFU3dnQ1JNTWcxMDhvZ0lLamkrZmdBZFREd0tCZ1FEYlpOV0piSTJlNzNGbTJXaFl0eVJDcE5adWRmWUcxbk1JCmFtRlIwcFdiOVRGdUY5Y0E1VlRZdmx5UVJiMDh3cHRUcGVweGJHZ2lOUjIzeGxlV2d0VGE1YVE1aytOcTltMmgKNXlVWDBSUDJDK1UyTEVjaUlxMXJmcWM2Nk9zMDhaMUdKRFBtY1RhT2NOYTdjREdkTjRSUUZoQ0hMeWM3cExxTgpOelVrMmkwTjN3S0JnUUNRSUNGUzlZS2k4eUZCSGV4N3ZxcUhUcnJCaU5LcjBXZFZ6RmZEV1ZreUdyZXNEbHJ6CjhSVGJTS3R2ZDJ6eVlJT3JpUEl5VlRPd240UUFWbnVpdjhvRHpVM1RDajdGOW44MENyTUZwRGRGdUJmVWRuVloKQVMzaVkrMWV0Q0d5NDJJVDlrYVpJaWdMcjIwVTVaK0wzUE1mOWJLQTQ2UlFvY0c0VU1ZelZCVEZId0tCZ0JGYQpxSWwyVEwyRnN6S3ZmOUdFcXhtYWNGdk1lT21SalFmZFlsVldrdjhESmlYUFBQS1ZNV0R6cmQ2N3BYeG82R0IxCmYxWDVmVU0zY0dKWkRoU1p4THlMN2JHZ1FSejA0VGN0VVlIUXlBTnViWE1iallUbHVWSUhjckwyT2FTMmQvcFUKWXNhWHJma1djK1hmdWd6MWwwRytmUkEwYXFZTkliU0o2V3BBMTgrQkFvR0JBSTdjVzJRd3JvR0ViaUk5MDZUbgpJSW1CQWxWMHp2WDB3TnpDdnBiVFZSVklUQWh6L3c2cG5yUjN1MlpZZDBRZGVzZUhtRUlzbHAvRHd5RmNULzVoCkRvUEI2TDNoYnpaeVAxVUZVQXpyUHYrc2pIRzZRTnBhV1hUa0xPQmF6RFdlWE5TL0VCL21xRllUSFpweHI1S3EKV3AvWmF4ZEZBM0lPWjdpVXEzcXhucklBCi0tLS0tRU5EIFBSSVZBVEUgS0VZLS0tLS0K');
        $badSig = $this->clerkJwt($otherPrivateKey, 'kid-stage3-2', 'user_claims', 'sess_4');
        $this->getJson('/api/auth/me', $this->authHeaders($badSig))->assertUnauthorized();
    }

    public function test_unlinked_or_blocked_clerk_identity_gets_401_or_403(): void
    {
        [$privateKey, $jwks] = $this->makeKeySet('kid-stage3-3');
        $this->configureClerk($jwks);

        $unlinked = $this->clerkJwt($privateKey, 'kid-stage3-3', 'user_unlinked', 'sess_unlinked');
        $this->getJson('/api/auth/me', $this->authHeaders($unlinked))->assertUnauthorized();

        $blocked = $this->makeUser('admin', ['status' => 'suspended']);
        $blocked->forceFill(['clerk_user_id' => 'user_blocked', 'clerk_linked_at' => now()])->save();
        $blockedToken = $this->clerkJwt($privateKey, 'kid-stage3-3', 'user_blocked', 'sess_blocked');
        $this->getJson('/api/auth/me', $this->authHeaders($blockedToken))->assertStatus(401);
    }

    public function test_super_admin_clerk_session_requires_mfa_bound_to_sid_and_local_user(): void
    {
        [$privateKey, $jwks] = $this->makeKeySet('kid-stage3-4');
        $this->configureClerk($jwks);

        $user = $this->makeUser('super_admin');
        $mfa = app(MfaService::class);
        $secret = $mfa->generateSecret();
        $user->forceFill([
            'clerk_user_id' => 'user_sa',
            'clerk_linked_at' => now(),
            'mfa_secret' => $secret,
            'mfa_enabled_at' => now(),
        ])->save();

        $sidA = 'sess_super_a';
        $sidB = 'sess_super_b';
        $tokenA = $this->clerkJwt($privateKey, 'kid-stage3-4', 'user_sa', $sidA);

        // No MFA stamp for this Clerk session => blocked.
        $this->getJson('/api/auth/me', $this->authHeaders($tokenA))
            ->assertStatus(403)
            ->assertJsonPath('mfa_required', true);

        // Wrong/invalid frontend status is not trusted; verify with real TOTP.
        $code = $mfa->currentCode($secret);
        $this->postJson('/api/auth/mfa/verify-clerk-session', ['code' => $code], $this->authHeaders($tokenA))
            ->assertOk()
            ->assertJsonPath('success', true);

        // Same sid+local user is now allowed.
        $this->getJson('/api/auth/me', $this->authHeaders($tokenA))->assertOk();

        // Different Clerk session id must NOT be reusable.
        $tokenB = $this->clerkJwt($privateKey, 'kid-stage3-4', 'user_sa', $sidB);
        $this->getJson('/api/auth/me', $this->authHeaders($tokenB))
            ->assertStatus(403)
            ->assertJsonPath('mfa_required', true);

        $this->assertTrue(MfaVerification::isClerkSessionVerified((int) $user->id, $sidA));
        $this->assertFalse(MfaVerification::isClerkSessionVerified((int) $user->id, $sidB));
    }

    public function test_clerk_mfa_verification_rejected_without_verified_clerk_sid(): void
    {
        [$privateKey, $jwks] = $this->makeKeySet('kid-stage3-5');
        $this->configureClerk($jwks);

        $user = $this->makeUser('admin');
        $secret = app(MfaService::class)->generateSecret();
        $user->forceFill([
            'clerk_user_id' => 'user_no_sid',
            'clerk_linked_at' => now(),
            'mfa_secret' => $secret,
            'mfa_enabled_at' => now(),
        ])->save();

        // Token without sid claim cannot be MFA-verified.
        $token = $this->clerkJwt($privateKey, 'kid-stage3-5', 'user_no_sid', null);
        $this->postJson('/api/auth/mfa/verify-clerk-session', ['code' => app(MfaService::class)->currentCode($secret)], $this->authHeaders($token))
            ->assertStatus(403);
    }

    public function test_webhook_signature_verification_replay_and_duplicate_delivery(): void
    {
        config(['clerk.webhook_signing_secret' => 'whsec_' . base64_encode('test-secret')]);

        $payload = [
            'type' => 'user.created',
            'timestamp' => time() * 1000,
            'data' => ['id' => 'user_wh_1', 'email_addresses' => [['id' => 'em1', 'email_address' => 'wh1@example.test', 'verification' => ['status' => 'verified']]], 'primary_email_address_id' => 'em1'],
        ];
        $raw = json_encode($payload);
        $headers = $this->svixHeaders($raw, 'msg_1', (string) time(), 'test-secret');

        $this->call('POST', '/api/webhooks/clerk', [], [], [], $this->serverHeaders($headers), $raw)
            ->assertOk()
            ->assertJsonPath('success', true);

        // Duplicate delivery/replay of same svix-id is idempotent.
        $this->call('POST', '/api/webhooks/clerk', [], [], [], $this->serverHeaders($headers), $raw)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertSame(1, DB::table('clerk_webhook_events')->where('svix_id', 'msg_1')->count());

        // Invalid signature rejected.
        $badHeaders = $headers;
        $badHeaders['svix-signature'] = 'v1,invalid';
        $this->call('POST', '/api/webhooks/clerk', [], [], [], $this->serverHeaders($badHeaders), $raw)
            ->assertStatus(400);
    }

    public function test_webhook_out_of_order_and_blocked_identity_not_restored(): void
    {
        config(['clerk.webhook_signing_secret' => 'whsec_' . base64_encode('test-secret')]);
        $user = $this->makeUser('admin', ['email' => 'wh2@example.test']);
        $user->forceFill(['clerk_user_id' => 'user_wh_2', 'clerk_linked_at' => now()])->save();

        $newerTs = time() * 1000;
        $olderTs = (time() - 120) * 1000;

        $deletePayload = ['type' => 'user.deleted', 'timestamp' => $newerTs, 'data' => ['id' => 'user_wh_2']];
        $deleteRaw = json_encode($deletePayload);
        $deleteHeaders = $this->svixHeaders($deleteRaw, 'msg_delete_newer', (string) time(), 'test-secret');
        $this->call('POST', '/api/webhooks/clerk', [], [], [], $this->serverHeaders($deleteHeaders), $deleteRaw)->assertOk();

        $user->refresh();
        $this->assertNull($user->clerk_user_id);
        $this->assertSame('active', $user->status);

        // Older update arrives later and must not restore/re-link.
        $updatePayload = ['type' => 'user.updated', 'timestamp' => $olderTs, 'data' => ['id' => 'user_wh_2', 'first_name' => 'Restored', 'last_name' => 'User']];
        $updateRaw = json_encode($updatePayload);
        $updateHeaders = $this->svixHeaders($updateRaw, 'msg_update_older', (string) (time() + 1), 'test-secret');
        $this->call('POST', '/api/webhooks/clerk', [], [], [], $this->serverHeaders($updateHeaders), $updateRaw)->assertOk();

        $user->refresh();
        $this->assertNull($user->clerk_user_id);
        $this->assertSame('active', $user->status);
        $this->assertDatabaseHas('clerk_webhook_events', ['svix_id' => 'msg_update_older', 'status' => 'ignored']);
    }

    public function test_webhook_does_not_create_or_merge_local_users_by_email(): void
    {
        config(['clerk.webhook_signing_secret' => 'whsec_' . base64_encode('test-secret')]);
        $local = $this->makeUser('admin', ['email' => 'existing@example.test']);
        $countBefore = User::count();

        $payload = [
            'type' => 'user.created',
            'timestamp' => time() * 1000,
            'data' => [
                'id' => 'user_wh_new',
                'email_addresses' => [['id' => 'em1', 'email_address' => 'existing@example.test', 'verification' => ['status' => 'verified']]],
                'primary_email_address_id' => 'em1',
            ],
        ];
        $raw = json_encode($payload);
        $headers = $this->svixHeaders($raw, 'msg_create_no_merge', (string) time(), 'test-secret');
        $this->call('POST', '/api/webhooks/clerk', [], [], [], $this->serverHeaders($headers), $raw)->assertOk();

        $this->assertSame($countBefore, User::count());
        $this->assertNull($local->fresh()->clerk_user_id);
        $this->assertDatabaseHas('clerk_identity_links', [
            'clerk_user_id' => 'user_wh_new',
            'local_user_id' => $local->id,
            'status' => 'pending_review',
        ]);
    }

    public function test_clerk_identity_deletion_does_not_disable_local_sanctum_account(): void
    {
        config(['clerk.webhook_signing_secret' => 'whsec_' . base64_encode('test-secret')]);
        $agency = $this->makeAgency('Delete Test Agency');
        $role = $this->makeRole('agency', 'agency_owner', ['properties.view']);
        $user = $this->makeUser('admin', ['email' => 'sanctum-survives@example.test']);
        $this->makeMember($user, $agency, $role);
        $user->forceFill(['clerk_user_id' => 'user_del_safe', 'clerk_linked_at' => now()])->save();

        $sanctumToken = $user->createToken('test-sanctum')->plainTextToken;
        $this->getJson('/api/auth/me', $this->authHeaders($sanctumToken))->assertOk();

        $payload = ['type' => 'user.deleted', 'timestamp' => time() * 1000, 'data' => ['id' => 'user_del_safe']];
        $raw = json_encode($payload);
        $headers = $this->svixHeaders($raw, 'msg_delete_safe', (string) time(), 'test-secret');
        $this->call('POST', '/api/webhooks/clerk', [], [], [], $this->serverHeaders($headers), $raw)->assertOk();

        $user->refresh();
        $this->assertNull($user->clerk_user_id);
        $this->assertNull($user->clerk_linked_at);
        $this->assertSame('active', $user->status);
        $this->assertDatabaseHas('agency_members', ['user_id' => $user->id, 'agency_id' => $agency->id]);

        // Existing Sanctum authentication remains unaffected.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me', $this->authHeaders($sanctumToken))
            ->assertOk()
            ->assertJsonPath('user.email', 'sanctum-survives@example.test');
    }

    public function test_webhook_lock_contention_is_retryable_and_does_not_poison_idempotency(): void
    {
        config(['clerk.webhook_signing_secret' => 'whsec_' . base64_encode('test-secret')]);
        $payload = ['type' => 'user.updated', 'timestamp' => time() * 1000, 'data' => ['id' => 'user_lock_1', 'first_name' => 'A', 'last_name' => 'B']];
        $raw = json_encode($payload);
        $headers = $this->svixHeaders($raw, 'msg_lock_1', (string) time(), 'test-secret');

        $lock = Cache::lock('clerk:webhook:user:' . hash('sha256', 'user_lock_1'), 30);
        $this->assertTrue($lock->get());

        try {
            $this->call('POST', '/api/webhooks/clerk', [], [], [], $this->serverHeaders($headers), $raw)
                ->assertStatus(503);
        } finally {
            $lock->release();
        }

        // Contention must not poison svix-id idempotency; same event retries successfully.
        $this->assertDatabaseMissing('clerk_webhook_events', ['svix_id' => 'msg_lock_1']);
        $this->call('POST', '/api/webhooks/clerk', [], [], [], $this->serverHeaders($headers), $raw)
            ->assertOk();
        $this->assertDatabaseHas('clerk_webhook_events', ['svix_id' => 'msg_lock_1', 'status' => 'processed']);
    }

    private function clerkJwt(string $privateKey, string $kid, string $sub, ?string $sid, array $overrides = []): string
    {
        $claims = array_merge([
            'sub' => $sub,
            'iss' => 'https://clerk.example.test',
            'azp' => 'https://app.example.test',
            'exp' => time() + 300,
            'iat' => time() - 10,
        ], $overrides);
        if ($sid !== null) {
            $claims['sid'] = $sid;
        }
        return JWT::encode($claims, $privateKey, 'RS256', $kid);
    }

    private function makeKeySet(string $kid): array
    {
        $privateKey = base64_decode('LS0tLS1CRUdJTiBQUklWQVRFIEtFWS0tLS0tCk1JSUV2Z0lCQURBTkJna3Foa2lHOXcwQkFRRUZBQVNDQktnd2dnU2tBZ0VBQW9JQkFRQ292UnNYaW00cDF5NXYKSitaWW5aWXZDZzdFakVHWVh3NC95SVhndmd3ak9kaFpNSG5veEdTY1V4QlVlWHNQeEhzSnFTYzBMdEMva2xaNgpuOVJHR2RSS2dyN1YwSVVMVlQ2YWJqSjNoN2h2NnZ3ZnlGRHprRmxsS1RQTmVaS2ZJMjR1ZS8yejVRL0ZnT21sCm14TVlxY1Rlc3ZhSk1PbHJOTERmLyt3YnRHOUxYb3BHd04vRFgrbnp5SG5zaTRBZWo1Q0x1dllTbzZaeTBsR0gKK1NnUzNmQXhvSFlhVmhkQmpRemJiMWNqOXBEYmp2T1V5RE13dnRHYlArbmg4MGVZaDBzQ2NTOVhEekhvd0ErUgpZR3Z2b2x6NnVXM2R0TE1WS1pid255Ylc2WG1CMHNCdmpPVjFMRzFEa0lJY2VDa2ROMDZ0bTBVRy9aczVlcFFVCnZheENqNEQzQWdNQkFBRUNnZ0VBS0dZQ0Z2dy9ETWhtWnhsejVqSndjdm1pK0g2bDg3K0tUMDRJYzNxOHVEQlEKc21YUFFpSEcvc0JLVUJjM2xkcFNKTWw1Ujk2UGZ0WWYyMExwMVJDNUNVL05OYTZ6TTdmb2dadXhmSG1qZURRWAp3ZG81TzE4TGNCTlJ3amVCbVpVbmUzeVhESnRpVDhSaDdCSzVHellHR3RWWS9oYVdRK0w5Rjl3VFlMeXR5cXJIClY4TG1CcDJ4aVM2ci94NHdrSUVYem5QZURJMVBVdDJ0ODlFZEpKTEp3S0E2Q3pBdldhT1RoeFhWV0owVEl4ZjkKWFFMR1B6ZzlQTUhyVStsblVqTTdydGRQYmJZR2lEaXRlWE5CMmx6T3JkL3ZqbzkwbFpuNzJsTTVRTGd2TUxwcgpZZ3M3c2ozb0FaSWZObHUxNnFabndaOFBNWjcyWHl2MnJDby85eWZxQVFLQmdRRGtGM2h4cGN4VXlQdHhoQlJWCk1QOFhReE1rdE5Xc1FISDIyeFJ0UnBTeHlibkpvNkRKbkt4cHV6Uy9NOWdJUFdINitDblA2Ykt0dldmaGF0azMKLzRRRkltY0JQRGlTRnpyMWJwQTdQMEJkaUJGS2I0QzlibjRsWUZjeStCZTgwVEhuYXBQU2UrZGw2QWhQL0d1TQpFVXNIQXlIZHRkYkcvdHBGWXR6RzhReFc5d0tCZ1FDOVlvU2xkMHJjanVLMm54SWZSb1hLUmhNb2ZqbmJyd2trCllJa05qa3ZNelR6VmFMcnNZNzBYU0Q3RFpUdmx6VHhvQ2dsOHhWQnAyQ0dBTjJUTWhjYWE4NkJ6V1JFY25NcnAKMHNvaDFPa3NCT1piN0Y4UUkzVmYyeXNmSmdGYkN1QlVkc0dPYlJlcTFRWXArZEswZEI0Sk1XcGEvdXNoWGZQQgprQkRRQlJtbUFRS0JnUURRSXFheXRnT2wzcHlyOGtXSGs2VkMrZDhQSU1EV1pSeFprWUtyVUx2QkhINGZoT1BrCjljWFMyWlNCWVhLaDJqbDloVlRLTjh2bmhLMjFZZ1lEZG5ObktBUnNlU0o2RlI2azlaWkJxaTgyNmtJMDlWaTYKQTRpeTNKM1ZrZFEvWlhtdlhXNjBwSUg4V09hMDduYkpJc0tmREhtcjBoSENGcTdnb0Iwc29LdU04d0tCZ0MvUgpCeExNR3QrelIvUzZGeFpFZFJWTU9od1lPcjJINVRRRkY3V1BmdjMzdCt0ZUpRdjRaczdSRTkrNzJMSzk3Z21LCnR6aUVqVGdjTk9FdG0wcTBZQi9SY1dxT1MyN0ErODZyeFJOanNYZkd5Tzdlc0dYZnZndjB4MTkyOWhLcG5WaFcKSDZxNVNxZDhYN0VMZmJMSU9xa3hpOXZyenl3K2o0UUl2dVgyMDdJQkFvR0JBTmNPVGdxL2RybkxyaHFhM3phdwpUNnJKWmtRM3o5YlkwK09zbFpwUCtaQlh2SVNGa0JpRUVmY01IR2VkaStsbE4wR0c1U2JKTXFHNlNmWmE5emdhClNmSmtMOFRRQ1lPR2hDeHRnNlRoNStnd2F0Y0F6TkR3RU8yVEt6c2NEMS81aVZ1VDRoQ3pXUStnclRkYlBteTAKU2ZnL2RqV0JwVE90WGMvVzFVQnNxRks2Ci0tLS0tRU5EIFBSSVZBVEUgS0VZLS0tLS0K');
        $jwks = ['keys' => [[
            'kty' => 'RSA', 'kid' => $kid, 'use' => 'sig', 'alg' => 'RS256',
            'n' => 'qL0bF4puKdcubyfmWJ2WLwoOxIxBmF8OP8iF4L4MIznYWTB56MRknFMQVHl7D8R7CaknNC7Qv5JWep_URhnUSoK-1dCFC1U-mm4yd4e4b-r8H8hQ85BZZSkzzXmSnyNuLnv9s-UPxYDppZsTGKnE3rL2iTDpazSw3__sG7RvS16KRsDfw1_p88h57IuAHo-Qi7r2EqOmctJRh_koEt3wMaB2GlYXQY0M229XI_aQ247zlMgzML7Rmz_p4fNHmIdLAnEvVw8x6MAPkWBr76Jc-rlt3bSzFSmW8J8m1ul5gdLAb4zldSxtQ5CCHHgpHTdOrZtFBv2bOXqUFL2sQo-A9w',
            'e' => 'AQAB',
        ]]];
        return [$privateKey, $jwks];
    }

    private function configureClerk(array $jwks): void
    {
        Cache::flush();
        config([
            'clerk.enabled' => true,
            'clerk.allow_production' => false,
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

    private function svixHeaders(string $raw, string $id, string $timestamp, string $secret): array
    {
        $signed = $id . '.' . $timestamp . '.' . $raw;
        $sig = base64_encode(hash_hmac('sha256', $signed, $secret, true));
        return [
            'svix-id' => $id,
            'svix-timestamp' => $timestamp,
            'svix-signature' => 'v1,' . $sig,
        ];
    }

    private function serverHeaders(array $headers): array
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach ($headers as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        return $server;
    }
}
