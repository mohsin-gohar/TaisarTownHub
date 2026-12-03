<?php

namespace Tests\Unit;

use App\Services\MalwareScanner;
use App\Services\RemoteClamAVScanner;
use App\Support\MalwareScanResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Fake remote malware service tests. These exercise the HTTP adapter with
 * Http::fake(); they are NOT real remote-scanner integration tests.
 */
class RemoteClamAVScannerTest extends BaseTestCase
{
    private const URL = 'https://scanner.example.test/scan';
    private const TOKEN = 'test-service-token';
    private const KEY = 'test-signing-key';

    /** @var array<int,string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }
        $this->tempFiles = [];
        parent::tearDown();
    }

    private function scanner(bool $failClosed = false, array $overrides = []): RemoteClamAVScanner
    {
        return new RemoteClamAVScanner(
            $overrides['url'] ?? self::URL,
            $overrides['token'] ?? self::TOKEN,
            $overrides['key'] ?? self::KEY,
            $failClosed,
            $overrides['timeout'] ?? 5,
            $overrides['retry'] ?? 0,
            0,
            $overrides['max_bytes'] ?? 1024,
            true,
        );
    }

    private function file(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tthremote_');
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;
        return $path;
    }

    /** Laravel's fake Request::header() returns an array of values. */
    private function header(Request $request, string $name): string
    {
        $value = $request->header($name);
        if (is_array($value)) {
            return (string) (reset($value) ?: '');
        }
        return (string) ($value ?? '');
    }

    private function signed(array $payload, ?string $key = null, int $status = 200)
    {
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = 'sha256=' . hash_hmac('sha256', $raw, $key ?? self::KEY);
        return Http::response($raw, $status, [
            'Content-Type' => 'application/json',
            'X-TTH-Response-Signature' => $signature,
        ]);
    }

    private function verdict(array $overrides = []): array
    {
        return array_merge([
            'status' => 'clean',
            'sha256' => '',
            'request_id' => '',
            'scanner' => 'clamav',
            'engine_version' => 'test',
            'signature_version' => 'test',
            'scanned_at' => now()->toIso8601String(),
            'threats' => [],
        ], $overrides);
    }

    private function respondWithChecksumAndNonce(array $overrides = []): \Closure
    {
        return function (Request $request) use ($overrides) {
            $sha256 = $this->header($request, 'X-TTH-Scan-SHA256');
            $nonce = $this->header($request, 'X-TTH-Scan-Nonce');
            return $this->signed($this->verdict(array_merge([
                'sha256' => $sha256,
                'request_id' => $nonce,
            ], $overrides)));
        };
    }

    public function test_clean_verdict_requires_signed_response_and_sends_file_bytes(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::URL => $this->respondWithChecksumAndNonce(['status' => 'clean'])]);

        $contents = 'harmless document bytes';
        $result = $this->scanner()->scan($this->file($contents));

        $this->assertTrue($result->isClean);
        $this->assertFalse($result->skipped);
        $this->assertSame('clamav-remote', $result->scanner);
        Http::assertSent(function (Request $request) use ($contents) {
            $body = (string) $request->body();
            return str_contains($body, $contents)
                && $request->hasHeader('Authorization', 'Bearer ' . self::TOKEN)
                && $request->hasHeader('X-TTH-Scan-Signature')
                && $request->hasHeader('X-TTH-Scan-SHA256')
                && !str_contains($body, sys_get_temp_dir());
        });
    }

    public function test_infected_verdict_returns_threats_and_is_not_clean(): void
    {
        Http::fake([self::URL => $this->respondWithChecksumAndNonce([
            'status' => 'infected',
            'threats' => ['Eicar-Test-Signature'],
        ])]);

        $result = $this->scanner()->scan($this->file('test'));

        $this->assertFalse($result->isClean);
        $this->assertFalse($result->skipped);
        $this->assertContains('Eicar-Test-Signature', $result->threats);
    }

    public function test_unavailable_configuration_fails_closed_when_enabled(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $path = $this->file('test');

        $open = $this->scanner(false, ['url' => '', 'token' => '', 'key' => ''])->scan($path);
        $this->assertTrue($open->skipped);
        $this->assertFalse($open->isClean);

        $closed = $this->scanner(true, ['url' => '', 'token' => '', 'key' => ''])->scan($path);
        $this->assertFalse($closed->skipped);
        $this->assertFalse($closed->isClean);
        $this->assertContains('scan_unavailable', $closed->threats);
        Http::assertNothingSent();
    }

    public function test_plain_http_endpoint_is_rejected(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $result = $this->scanner(false, ['url' => 'http://scanner.example.test/scan'])
            ->scan($this->file('test'));

        $this->assertFalse($result->isClean);
        $this->assertFalse($this->scanner(false, ['url' => 'http://scanner.example.test/scan'])->isAvailable());
    }

    public function test_timeout_connection_failure_is_retried_and_never_clean(): void
    {
        $attempts = 0;
        Http::fake([self::URL => function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('simulated timeout');
        }]);

        $result = $this->scanner(false, ['retry' => 1])->scan($this->file('test'));

        $this->assertFalse($result->isClean);
        $this->assertSame(2, $attempts);
    }

    public function test_invalid_authentication_is_not_retried_and_never_clean(): void
    {
        $attempts = 0;
        Http::fake([self::URL => function () use (&$attempts) {
            $attempts++;
            return Http::response('{}', 401);
        }]);

        $result = $this->scanner(false, ['retry' => 2])->scan($this->file('test'));

        $this->assertFalse($result->isClean);
        $this->assertSame('remote_scanner_auth_failed', $result->skipReason);
        $this->assertSame(1, $attempts);
    }

    public function test_invalid_response_signature_is_not_clean(): void
    {
        $path = $this->file('test');
        Http::fake([self::URL => function (Request $request) {
            $payload = $this->verdict([
                'sha256' => $this->header($request, 'X-TTH-Scan-SHA256'),
                'request_id' => $this->header($request, 'X-TTH-Scan-Nonce'),
            ]);
            return $this->signed($payload, 'wrong-signing-key');
        }]);

        $result = $this->scanner()->scan($path);

        $this->assertFalse($result->isClean);
        $this->assertSame('remote_scanner_invalid_signature', $result->skipReason);
    }

    public function test_unsigned_response_is_not_clean(): void
    {
        Http::fake([self::URL => Http::response('{"status":"clean"}', 200)]);

        $result = $this->scanner()->scan($this->file('test'));

        $this->assertFalse($result->isClean);
        $this->assertSame('remote_scanner_unsigned_response', $result->skipReason);
    }

    public function test_checksum_mismatch_is_not_clean(): void
    {
        Http::fake([self::URL => function (Request $request) {
            return $this->signed($this->verdict([
                'sha256' => str_repeat('0', 64),
                'request_id' => $this->header($request, 'X-TTH-Scan-Nonce'),
            ]));
        }]);

        $result = $this->scanner()->scan($this->file('test'));

        $this->assertFalse($result->isClean);
        $this->assertSame('remote_scanner_checksum_mismatch', $result->skipReason);
    }

    public function test_malformed_signed_response_is_not_clean(): void
    {
        $raw = '{not-json';
        Http::fake([self::URL => Http::response($raw, 200, [
            'X-TTH-Response-Signature' => 'sha256=' . hash_hmac('sha256', $raw, self::KEY),
        ])]);

        $result = $this->scanner()->scan($this->file('test'));

        $this->assertFalse($result->isClean);
        $this->assertSame('remote_scanner_malformed_response', $result->skipReason);
    }

    public function test_oversized_upload_is_rejected_before_any_request(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $result = $this->scanner(false, ['max_bytes' => 4])->scan($this->file('more than four bytes'));

        $this->assertFalse($result->isClean);
        $this->assertSame('file_too_large', $result->skipReason);
        Http::assertNothingSent();
    }

    public function test_retry_after_temporary_outage_can_succeed(): void
    {
        $attempts = 0;
        Http::fake([self::URL => function (Request $request) use (&$attempts) {
            $attempts++;
            if ($attempts === 1) {
                return Http::response('{}', 503);
            }
            return $this->signed($this->verdict([
                'sha256' => $this->header($request, 'X-TTH-Scan-SHA256'),
                'request_id' => $this->header($request, 'X-TTH-Scan-Nonce'),
            ]));
        }]);

        $result = $this->scanner(false, ['retry' => 1])->scan($this->file('test'));

        $this->assertTrue($result->isClean);
        $this->assertSame(2, $attempts);
    }

    public function test_duplicate_scan_request_with_stale_nonce_is_rejected(): void
    {
        $nonces = [];
        Http::fake([self::URL => function (Request $request) use (&$nonces) {
            $nonce = $this->header($request, 'X-TTH-Scan-Nonce');
            $nonces[] = $nonce;
            $replyNonce = count($nonces) === 1 ? $nonce : ($nonces[0] ?? '');
            return $this->signed($this->verdict([
                'sha256' => $this->header($request, 'X-TTH-Scan-SHA256'),
                'request_id' => $replyNonce,
            ]));
        }]);

        $path = $this->file('same bytes both times');
        $first = $this->scanner()->scan($path);
        $second = $this->scanner()->scan($path);

        $this->assertTrue($first->isClean);
        $this->assertFalse($second->isClean);
        $this->assertCount(2, $nonces);
        $this->assertNotSame($nonces[0], $nonces[1]);
    }

    public function test_provider_binding_defaults_to_local_and_opt_in_remote(): void
    {
        config()->set('malware.enabled', true);
        config()->set('malware.scanner', 'clamav');
        $this->assertInstanceOf(\App\Services\ClamAVScanner::class, $this->app->make(MalwareScanner::class));

        // Fresh application instance so the singleton is resolved with new config.
        $this->refreshApplication();
        config()->set('malware.enabled', true);
        config()->set('malware.scanner', 'remote');
        $this->assertInstanceOf(RemoteClamAVScanner::class, $this->app->make(MalwareScanner::class));
    }

    public function test_master_switch_still_disables_all_drivers(): void
    {
        config()->set('malware.enabled', false);
        config()->set('malware.scanner', 'remote');
        $this->assertInstanceOf(\App\Services\DisabledMalwareScanner::class, $this->app->make(MalwareScanner::class));
    }
}
