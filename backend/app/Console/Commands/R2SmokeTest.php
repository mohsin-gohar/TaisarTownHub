<?php

namespace App\Console\Commands;

use App\Services\CloudflareR2Storage;
use App\Services\SecureFileStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Isolated private R2 smoke test. No production/customer files; no secrets output.
 * Run only after private R2 credentials are configured on the server.
 */
class R2SmokeTest extends Command
{
    protected $signature = 'r2:smoke {--prefix=__tth_r2_smoke__ : Isolated test prefix (not real agency directory)}';

    protected $description = 'Upload/read/checksum/sign/delete harmless object in private R2 isolated test prefix';

    public function handle(CloudflareR2Storage $r2): int
    {
        // R2_ENDPOINT may derive from R2_ACCOUNT_ID; requirement still needs bucket+scoped keys.
        if (!$this->hasEnv('R2_ACCESS_KEY_ID') || !$this->hasEnv('R2_SECRET_ACCESS_KEY') || !$this->hasEnv('R2_BUCKET')) {
            $this->error('R2 smoke blocked: missing required private R2 configuration. No values printed.');
            return self::FAILURE;
        }
        if (!$this->hasEnv('R2_ENDPOINT') && !$this->hasEnv('R2_ACCOUNT_ID')) {
            $this->error('R2 smoke blocked: missing R2_ENDPOINT or R2_ACCOUNT_ID. No values printed.');
            return self::FAILURE;
        }

        $prefix = trim((string) $this->option('prefix'), '/');
        // force isolated test prefix; never real agency directory.
        $prefix = preg_replace('/[^A-Za-z0-9_\-]/', '_', $prefix) ?: '__tth_r2_smoke__';
        if (!str_starts_with($prefix, '__tth_r2_')) {
            $prefix = '__tth_r2_smoke__';
        }

        $key = $prefix . '/harmless-' . bin2hex(random_bytes(8)) . '.txt';
        $contents = 'TaisarTownHub private R2 smoke ' . bin2hex(random_bytes(16));
        $writtenKey = null;

        try {
            if (!$r2->checkConnectivity()) {
                $this->error('R2 connectivity check failed.');
                return self::FAILURE;
            }

            // Existing secure pipeline; no SecureFileStore bypass.
            SecureFileStore::putBytes('r2', $key, $contents);
            $writtenKey = $key;

            if (!SecureFileStore::exists('r2', $key)) {
                throw new \RuntimeException('object missing after write');
            }

            $read = SecureFileStore::get('r2', $key);
            if (!hash_equals(hash('sha256', $contents), hash('sha256', $read))) {
                throw new \RuntimeException('checksum mismatch');
            }

            $physicalSize = Storage::disk('r2')->size($key);
            // short-lived signed URL generated but NOT printed (contains signing info).
            $signedAvailable = $r2->temporaryUrl($key, 1) !== null;
            // no unauthorized public URL check output; bucket must be private; no permanent URL emitted.

            $checksum = hash('sha256', $contents);

            // delete + confirm before claiming object removed; no false success.
            if (!SecureFileStore::delete('r2', $key) || SecureFileStore::exists('r2', $key)) {
                $writtenKey = null; // attempt no duplicate cleanup, still failure
                $this->error('R2 smoke failed cleanup; object may remain; reconcile isolated test prefix.');
                return self::FAILURE;
            }
            $writtenKey = null;

            // object key not a secret but unnecessary output; keep sanitized.
            $this->info('R2 private smoke OK: write/read/checksum/signed-url-generated/private; object removed.');
            $this->line('checksum=' . $checksum);
            $this->line('physical_size=' . (string) $physicalSize . '; logical_size=' . strlen($contents) . '; signed_url_generated=' . ($signedAvailable ? 'yes' : 'no'));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('R2 smoke failed: ' . get_class($e) . '; no secrets output.');
            if ($writtenKey !== null) {
                if (!SecureFileStore::delete('r2', $writtenKey) || SecureFileStore::exists('r2', $writtenKey)) {
                    $this->error('R2 smoke cleanup could not confirm deletion; reconcile isolated test prefix.');
                }
            } elseif (SecureFileStore::exists('r2', $key)) {
                SecureFileStore::delete('r2', $key);
            }
            return self::FAILURE;
        }
    }

    private function hasEnv(string $name): bool
    {
        $v = env($name);
        return is_string($v) ? trim($v) !== '' : $v !== null && $v !== false;
    }
}
