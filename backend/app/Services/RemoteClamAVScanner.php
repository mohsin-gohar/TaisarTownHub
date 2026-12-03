<?php

namespace App\Services;

use App\Support\MalwareScanResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Remote private ClamAV scanning service adapter.
 *
 * This adapter is OPTIONAL. It is selected only when MALWARE_SCANNER=remote;
 * the built-in local `ClamAVScanner` remains the default and is untouched.
 * It implements the existing MalwareScanner contract, so controllers, quarantine,
 * rescan, vault encryption and fail-closed behavior are unchanged.
 *
 * Security model:
 *   - HTTPS only. Plain HTTP endpoints are rejected (config-level unavailable).
 *   - Service-to-service auth: Bearer token + HMAC-SHA256 request signature over
 *     a canonical payload containing the exact file digest, size, timestamp and
 *     a random nonce. Secrets are server-side only and never logged.
 *   - The scanner returns a JSON verdict with a detached HMAC-SHA256 signature
 *     in the X-TTH-Response-Signature header over the exact raw response body.
 *     A 200 response alone is NEVER a clean verdict.
 *   - The response must bind to the exact submitted checksum AND request nonce.
 *   - Any auth failure, malformed response, checksum mismatch, timeout, service
 *     outage or non-verdict status is a scan failure (fail-closed when enabled).
 *   - No file content, token, signature or path is written to logs.
 */
class RemoteClamAVScanner implements MalwareScanner
{
    private const SCANNER_NAME = 'clamav-remote';

    public function __construct(
        private string $url,
        private string $token,
        private string $signingKey,
        private bool $failClosed = false,
        private int $timeout = 30,
        private int $retries = 1,
        private int $retryDelayMs = 200,
        private int $maxBytes = 26214400,
        private bool $verifyTls = true,
    ) {}

    public function isAvailable(): bool
    {
        return $this->configured() && str_starts_with(strtolower($this->url), 'https://');
    }

    public function scan(string $filePath): MalwareScanResult
    {
        if (!$this->configured()) {
            return $this->failure('remote_scanner_not_configured');
        }
        if (!str_starts_with(strtolower($this->url), 'https://')) {
            return $this->failure('remote_scanner_requires_https');
        }
        if (!is_file($filePath) || !is_readable($filePath)) {
            return $this->failure('file_not_readable');
        }

        $size = (int) filesize($filePath);
        if ($size < 0) {
            return $this->failure('invalid_file_size');
        }
        if ($size > $this->maxBytes) {
            // Never send oversized content; never treat it as a clean verdict.
            Log::warning('Remote malware scan rejected: file exceeds configured size limit', [
                'scanner' => self::SCANNER_NAME,
                'extension' => strtolower(pathinfo($filePath, PATHINFO_EXTENSION)),
            ]);
            return $this->failure('file_too_large');
        }

        $contents = @file_get_contents($filePath);
        if ($contents === false || strlen($contents) !== $size) {
            return $this->failure('file_read_incomplete');
        }

        $sha256 = hash('sha256', $contents);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = $this->requestSignature($sha256, $size, $timestamp, $nonce);

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/octet-stream',
            'Authorization' => 'Bearer ' . $this->token,
            'X-TTH-Scan-SHA256' => $sha256,
            'X-TTH-Scan-Size' => (string) $size,
            'X-TTH-Scan-Timestamp' => $timestamp,
            'X-TTH-Scan-Nonce' => $nonce,
            'X-TTH-Scan-Signature' => 'sha256=' . $signature,
        ];

        $attempts = max(0, $this->retries) + 1;
        $lastReason = 'remote_scanner_no_response';

        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            try {
                $request = Http::withHeaders($headers)
                    ->timeout($this->timeout)
                    ->withOptions(['verify' => $this->verifyTls]);

                $response = $request->post($this->url, $contents);

                if ($response->status() === 401 || $response->status() === 403) {
                    // Authentication failures are NOT retryable and never clean.
                    Log::warning('Remote malware scan authentication failed', ['scanner' => self::SCANNER_NAME]);
                    return $this->failure('remote_scanner_auth_failed');
                }

                if ($response->status() === 429 || $response->status() >= 500) {
                    $lastReason = 'remote_scanner_temporarily_unavailable';
                    $this->sleepBeforeRetry($attempt, $attempts);
                    continue;
                }

                if (!$response->successful()) {
                    Log::warning('Remote malware scan returned an unsuccessful HTTP status', [
                        'scanner' => self::SCANNER_NAME,
                        'status_code' => $response->status(),
                    ]);
                    return $this->failure('remote_scanner_http_error');
                }

                // Detached signature header: the HMAC covers the exact raw body,
                // so any change to status/checksum/threats invalidates it.
                $responseSignature = $response->header('X-TTH-Response-Signature');

                return $this->interpretResponse($responseSignature, $response->body(), $sha256, $nonce);
            } catch (ConnectionException $e) {
                // Timeout / DNS / TLS transport failure: retryable scan failure.
                $lastReason = 'remote_scanner_timeout_or_unreachable';
                $this->sleepBeforeRetry($attempt, $attempts);
            } catch (\Throwable $e) {
                // Any unexpected client failure is a scan failure, never clean.
                Log::warning('Remote malware scan client failure', [
                    'scanner' => self::SCANNER_NAME,
                    'exception' => get_class($e),
                ]);
                return $this->failure('remote_scanner_client_error');
            }
        }

        Log::warning('Remote malware scan exhausted retries', ['scanner' => self::SCANNER_NAME]);
        return $this->failure($lastReason);
    }

    private function interpretResponse(?string $responseSignature, string $rawBody, string $expectedSha256, string $expectedNonce): MalwareScanResult
    {
        if (!is_string($responseSignature) || !str_starts_with($responseSignature, 'sha256=')) {
            Log::warning('Remote malware scan response is unsigned', ['scanner' => self::SCANNER_NAME]);
            return $this->failure('remote_scanner_unsigned_response');
        }

        $expectedSignature = hash_hmac('sha256', $rawBody, $this->signingKey);
        // Verify BEFORE using any field. The signature covers the exact raw
        // response body, so modifying status/checksum/threats invalidates it.
        $candidate = substr($responseSignature, strlen('sha256='));
        if (!hash_equals($expectedSignature, $candidate)) {
            Log::warning('Remote malware scan response signature mismatch', ['scanner' => self::SCANNER_NAME]);
            return $this->failure('remote_scanner_invalid_signature');
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            Log::warning('Remote malware scan returned malformed JSON', ['scanner' => self::SCANNER_NAME]);
            return $this->failure('remote_scanner_malformed_response');
        }

        $status = $payload['status'] ?? null;
        $checksum = $payload['sha256'] ?? null;
        $requestId = $payload['request_id'] ?? null;

        if (!is_string($status) || !in_array($status, ['clean', 'infected', 'error', 'timeout', 'unavailable'], true)) {
            Log::warning('Remote malware scan returned an unknown verdict status', ['scanner' => self::SCANNER_NAME]);
            return $this->failure('remote_scanner_invalid_status');
        }

        if (!is_string($checksum) || !hash_equals($expectedSha256, strtolower($checksum))) {
            Log::warning('Remote malware scan response checksum mismatch', ['scanner' => self::SCANNER_NAME]);
            return $this->failure('remote_scanner_checksum_mismatch');
        }

        if (!is_string($requestId) || !hash_equals($expectedNonce, $requestId)) {
            Log::warning('Remote malware scan response is not tied to this request', ['scanner' => self::SCANNER_NAME]);
            return $this->failure('remote_scanner_request_mismatch');
        }

        if ($status === 'clean') {
            return MalwareScanResult::clean(self::SCANNER_NAME);
        }

        if ($status === 'infected') {
            $threats = $payload['threats'] ?? [];
            $threats = is_array($threats) ? array_values(array_filter($threats, 'is_string')) : [];
            return MalwareScanResult::infected(self::SCANNER_NAME, $threats ?: ['remote_scan_infected']);
        }

        // error / timeout / unavailable are scan failures, never clean.
        return $this->failure('remote_scanner_' . $status);
    }

    private function failure(string $reason): MalwareScanResult
    {
        // Under fail-closed, emit the canonical 'scan_unavailable' threat token so
        // controllers reject even if their own fail-closed config were changed.
        return $this->failClosed
            ? MalwareScanResult::infected(self::SCANNER_NAME, ['scan_unavailable'])
            : MalwareScanResult::skipped(self::SCANNER_NAME, $reason);
    }

    private function configured(): bool
    {
        return $this->url !== '' && $this->token !== '' && $this->signingKey !== '';
    }

    private function requestSignature(string $sha256, int $size, string $timestamp, string $nonce): string
    {
        $path = (string) (parse_url($this->url, PHP_URL_PATH) ?: '/');
        $query = (string) (parse_url($this->url, PHP_URL_QUERY) ?: '');
        $canonical = implode("\n", [
            'POST',
            $path . ($query !== '' ? '?' . $query : ''),
            'sha256=' . $sha256,
            'size=' . $size,
            'timestamp=' . $timestamp,
            'nonce=' . $nonce,
        ]);

        return hash_hmac('sha256', $canonical, $this->signingKey);
    }

    private function sleepBeforeRetry(int $attempt, int $attempts): void
    {
        if ($attempt + 1 >= $attempts || $this->retryDelayMs <= 0) {
            return;
        }
        usleep($this->retryDelayMs * 1000);
    }
}
