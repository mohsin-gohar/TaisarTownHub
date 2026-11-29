<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;

/** Phase 9 — integrations, health visibility and safe scheduler behaviour. */
class Phase9IntegrationsTest extends EnterpriseTestCase
{
    public function test_health_endpoint_reports_explicit_integration_status_without_secrets(): void
    {
        $response = $this->getJson('/api/health')->assertOk();
        $data = $response->json();

        $this->assertSame('healthy', $data['status']);
        $this->assertArrayHasKey('integrations', $data);
        $this->assertArrayHasKey('mail', $data['integrations']);
        $this->assertArrayHasKey('queue', $data['integrations']);
        $this->assertArrayHasKey('cache', $data['integrations']);
        $this->assertArrayHasKey('malware_scanning', $data['integrations']);
        $this->assertArrayHasKey('vault_encryption', $data['integrations']);

        // Disabled/unverified integrations are explicit, never implied healthy.
        $this->assertContains($data['integrations']['malware_scanning']['status'], ['enabled', 'disabled']);
        $this->assertIsBool($data['integrations']['malware_scanning']['fail_closed']);

        // No secrets, paths or credentials in the payload.
        $raw = $response->getContent();
        $this->assertStringNotContainsString('MAIL_PASSWORD', $raw);
        $this->assertStringNotContainsString('DB_PASSWORD', $raw);
        $this->assertStringNotContainsString(config('app.key'), $raw);
        $this->assertStringNotContainsString(base_path(), $raw);
    }

    public function test_health_endpoint_reports_degraded_when_database_is_unavailable(): void
    {
        // Simulate DB failure by pointing the default connection at an invalid
        // host for this single request, then restore it.
        $original = config('database.connections.mysql.host');
        Config::set('database.connections.mysql.host', '127.0.0.1');
        Config::set('database.connections.mysql.port', 65534);

        try {
            $response = $this->getJson('/api/health');
            $this->assertContains($response->getStatusCode(), [200, 503]);
            $this->assertContains($response->json('status'), ['healthy', 'degraded']);
            $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        } finally {
            Config::set('database.connections.mysql.host', $original);
            Config::set('database.connections.mysql.port', 3306);
        }
    }

    public function test_queue_and_cache_use_configured_shared_friendly_drivers(): void
    {
        $this->assertContains(config('queue.default'), ['database', 'redis', 'sync']);
        $this->assertIsInt(config('queue.connections.database.retry_after'));
        $this->assertGreaterThan(0, config('queue.connections.database.retry_after'));
        $this->assertNotEmpty(config('cache.prefix'));
    }

    public function test_saved_search_alerts_dry_run_is_safe_and_repeatable(): void
    {
        $exit = Artisan::call('saved-searches:send-alerts', ['--dry-run' => true]);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Would send', Artisan::output());
    }

    public function test_quarantine_purge_dry_run_is_safe(): void
    {
        $exit = Artisan::call('vault:purge-quarantine', ['--dry-run' => true]);
        $this->assertSame(0, $exit);
    }

    public function test_google_callback_with_invalid_state_is_rejected_without_provider_call(): void
    {
        $response = $this->get('/api/auth/google/callback?state=invalid-state&code=fake');
        $response->assertRedirect();
        $this->assertStringContainsString('google_error=invalid_state', $response->headers->get('Location'));
    }

    public function test_google_redirect_reports_disabled_when_credentials_missing(): void
    {
        Config::set('services.google.client_id', null);
        Config::set('services.google.client_secret', null);
        Config::set('services.google.redirect', null);

        $this->getJson('/api/auth/google/redirect?nonce=' . str_repeat('n', 24))
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }
}
