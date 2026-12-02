<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\EnterpriseTestCase;

/**
 * Clerk (Svix) webhook boundary: signature verification, replay protection,
 * retry semantics and conservative identity sync.
 */
class ClerkWebhookTest extends EnterpriseTestCase
{
    private const RAW_SECRET = 'whsec-test-secret-value';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        config([
            'clerk.enabled' => true,
            'clerk.allow_production' => true,
            'clerk.webhook_signing_secret' => 'whsec_' . base64_encode(self::RAW_SECRET),
            'clerk.webhook_tolerance_seconds' => 300,
        ]);
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function sendWebhook(array $payload, string $svixId = 'msg_1', ?int $timestamp = null, ?string $signature = null)
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp ??= time();
        $signature ??= 'v1,' . base64_encode(hash_hmac(
            'sha256',
            $svixId . '.' . $timestamp . '.' . $body,
            self::RAW_SECRET,
            true
        ));

        return $this->call('POST', '/api/clerk/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_SVIX_ID' => $svixId,
            'HTTP_SVIX_TIMESTAMP' => (string) $timestamp,
            'HTTP_SVIX_SIGNATURE' => $signature,
        ], $body);
    }

    /**
     * @return array<string,mixed>
     */
    private function userPayload(string $type, string $clerkUserId, string $email, ?int $timestamp = null): array
    {
        return [
            'type' => $type,
            'timestamp' => $timestamp ?? time(),
            'data' => [
                'id' => $clerkUserId,
                'first_name' => 'Clerk',
                'last_name' => 'User',
                'email_addresses' => [[
                    'id' => 'idn_1',
                    'email_address' => $email,
                    'verification' => ['status' => 'verified'],
                ]],
                'primary_email_address_id' => 'idn_1',
            ],
        ];
    }

    public function test_valid_user_created_event_is_recorded_for_review(): void
    {
        $this->sendWebhook($this->userPayload('user.created', 'user_wh_1', 'wh@example.test'))
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('clerk_webhook_events', [
            'svix_id' => 'msg_1',
            'type' => 'user.created',
            'status' => 'processed',
            'reason' => 'recorded_for_review',
        ]);
        $this->assertDatabaseHas('clerk_identity_links', [
            'clerk_user_id' => 'user_wh_1',
            'status' => 'pending_review',
        ]);
    }

    public function test_replayed_delivery_is_idempotent(): void
    {
        $payload = $this->userPayload('user.created', 'user_wh_1', 'wh@example.test');

        $this->sendWebhook($payload)->assertStatus(200);
        $this->sendWebhook($payload)->assertStatus(200)->assertJsonPath('duplicate', true);

        $this->assertSame(1, DB::table('clerk_webhook_events')->where('svix_id', 'msg_1')->count());
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $this->sendWebhook(
            $this->userPayload('user.created', 'user_wh_1', 'wh@example.test'),
            'msg_bad',
            null,
            'v1,' . base64_encode('not-a-real-signature')
        )->assertStatus(400);

        $this->assertDatabaseMissing('clerk_webhook_events', ['svix_id' => 'msg_bad']);
    }

    public function test_stale_timestamp_is_rejected(): void
    {
        $this->sendWebhook(
            $this->userPayload('user.created', 'user_wh_1', 'wh@example.test', time() - 1000),
            'msg_old',
            time() - 1000
        )->assertStatus(400);
    }

    public function test_disabled_integration_hides_the_webhook(): void
    {
        config(['clerk.enabled' => false]);

        $this->sendWebhook($this->userPayload('user.created', 'user_wh_1', 'wh@example.test'))
            ->assertStatus(404);
    }

    public function test_user_deleted_revokes_only_the_clerk_mapping(): void
    {
        $user = $this->makeUser('operator', [
            'email' => 'wh@example.test',
            'clerk_user_id' => 'user_wh_1',
            'clerk_linked_at' => now(),
        ]);

        $this->sendWebhook($this->userPayload('user.deleted', 'user_wh_1', 'wh@example.test'))
            ->assertStatus(200);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'wh@example.test']);
        $this->assertNull($user->fresh()->clerk_user_id);
        $this->assertDatabaseHas('clerk_identity_links', [
            'clerk_user_id' => 'user_wh_1',
            'local_user_id' => $user->id,
            'status' => 'revoked',
            'reason' => 'clerk_user_deleted',
        ]);
    }

    public function test_user_updated_never_rewrites_a_blocked_account(): void
    {
        $user = $this->makeUser('operator', [
            'email' => 'old@example.test',
            'clerk_user_id' => 'user_wh_1',
            'status' => 'suspended',
        ]);

        $this->sendWebhook($this->userPayload('user.updated', 'user_wh_1', 'new@example.test'))
            ->assertStatus(200);

        $this->assertSame('old@example.test', $user->fresh()->email);
        $this->assertDatabaseHas('clerk_webhook_events', [
            'svix_id' => 'msg_1',
            'status' => 'ignored',
            'reason' => 'local_user_blocked_or_revoked',
        ]);
    }

    public function test_user_updated_syncs_a_verified_primary_email(): void
    {
        $user = $this->makeUser('operator', [
            'email' => 'old@example.test',
            'clerk_user_id' => 'user_wh_1',
        ]);

        $this->sendWebhook($this->userPayload('user.updated', 'user_wh_1', 'new@example.test'))
            ->assertStatus(200);

        $this->assertSame('new@example.test', $user->fresh()->email);
    }

    public function test_out_of_order_event_is_ignored(): void
    {
        $now = time();
        $this->sendWebhook($this->userPayload('user.created', 'user_wh_1', 'wh@example.test', $now), 'msg_new', $now)
            ->assertStatus(200);

        $this->sendWebhook($this->userPayload('user.created', 'user_wh_1', 'wh@example.test', $now - 120), 'msg_old', $now)
            ->assertStatus(200);

        $this->assertDatabaseHas('clerk_webhook_events', [
            'svix_id' => 'msg_old',
            'status' => 'ignored',
            'reason' => 'stale_or_out_of_order',
        ]);
    }
}
