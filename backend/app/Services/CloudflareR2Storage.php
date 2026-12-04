<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Cloudflare R2 (S3-compatible, PRIVATE) object store for agency files.
 *
 * Architecture (matches task):
 *   - Hostinger MySQL keeps users, agencies, bookings, permissions, file
 *     metadata and storage usage; R2 holds agency images/documents/PDFs/videos.
 *   - Laravel performs authorization, upload validation, tenant isolation,
 *     quota enforcement, file metadata, and secure downloads. Existing
 *     `SecureFileStore`, `FileVaultCrypto`, `MalwareScanner`, `AuthorizesApi`
 *     and `AgencyContext` are still applied by callers; this class only
 *     manages PRIVATE object keys/bytes on disk `r2`.
 *
 * Security:
 *   - PRIVATE bucket; NO permanent public object URLs are generated here;
 *     downloads are streamed via authenticated Laravel endpoints (or, if ever
 *     used, short-lived `temporaryUrl()`, never a permanent public link).
 *   - R2 keys/secrets are server-side only; never exposed to frontend, repo,
 *     logs, or responses. Errors logged WITHOUT secrets.
 *   - One private bucket; tenant isolation via `agency/{agency_id}/...`.
 *   - Optional private backend for SecureFileStore; NOT default; production
 *     local `documents` preserved unless `AGENCY_DOCUMENTS_DISK=r2` after
 *     credentials + connectivity verified. Not a bypass of SecureFileStore,
 *     malware, encryption, tenant authorization, or quota.
 *
 * Requires composer package `league/flysystem-aws-s3-v3` + server-only env
 * R2_ACCESS_KEY_ID / R2_SECRET_ACCESS_KEY / R2_BUCKET / R2_ENDPOINT (+ optional
 * R2_ACCOUNT_ID / R2_REGION / R2_ROOT / R2_USE_PATH_STYLE_ENDPOINT). No credentials invented.
 */
class CloudflareR2Storage
{
    public const DISK = 'r2';

    /** Allowed object kinds (tenant sub-prefixes). */
    public const KINDS = ['documents', 'properties', 'images', 'videos'];

    public function __construct(private string $disk = self::DISK) {}

    public function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk($this->disk);
    }

    /**
     * Build a safe tenant-prefixed object key.
     * `agency/{agency_id}/{kind}/{safe relative}`. No `..`, no leading `/`,
     * no backslashes, no NUL. kind restricted to KINDS.
     */
    public function key(string $agencyId, string $kind, string $relative): string
    {
        $agency = $this->sanitizeSegment($agencyId);
        if ($agency === '') {
            throw new RuntimeException('agency_id is required for R2 object key.');
        }

        if (!in_array($kind, self::KINDS, true)) {
            throw new RuntimeException('Unknown R2 object kind.');
        }

        $rel = $this->sanitizeRelative($relative);
        if ($rel === '') {
            throw new RuntimeException('object name is required for R2 object key.');
        }

        return "agency/{$agency}/{$kind}/{$rel}";
    }

    /**
     * Private write. Writes bytes, verifies existence, throws on failure;
     * caller must NOT update DB metadata until this returns. Returns key.
     */
    public function putObject(string $key, string $contents, string $mime = null): string
    {
        $key = $this->sanitizeKey($key);
        try {
            $ok = $this->disk()->put($key, $contents);
            if ($ok === false || !$this->disk()->exists($key)) {
                throw new RuntimeException('R2 put failed.');
            }
        } catch (\Throwable $e) {
            Log::error('R2 putObject failed', ['key_prefix' => $this->prefixOf($key), 'error' => $this->safeErr($e)]);
            throw $e;
        }

        return $key;
    }

    public function getObject(string $key): ?string
    {
        $key = $this->sanitizeKey($key);
        try {
            if (!$this->disk()->exists($key)) {
                return null;
            }
            return (string) $this->disk()->get($key);
        } catch (\Throwable $e) {
            Log::warning('R2 getObject failed', ['key_prefix' => $this->prefixOf($key), 'error' => $this->safeErr($e)]);
            return null;
        }
    }

    public function exists(string $key): bool
    {
        try {
            return $this->disk()->exists($this->sanitizeKey($key));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Secure deletion. Returns true if gone (or was absent). */
    public function deleteObject(string $key): bool
    {
        $key = $this->sanitizeKey($key);
        try {
            if (!$this->disk()->exists($key)) {
                return true;
            }
            $ok = $this->disk()->delete($key);
            return $ok !== false && !$this->disk()->exists($key);
        } catch (\Throwable $e) {
            Log::warning('R2 deleteObject failed', ['key_prefix' => $this->prefixOf($key), 'error' => $this->safeErr($e)]);
            return false;
        }
    }

    /** List object keys under a prefix (for orphan scan). */
    public function listObjects(string $prefix = ''): array
    {
        return $this->listObjectsOrFail($prefix) ?? [];
    }

    /**
     * List object keys, distinguishing "empty prefix" from "listing failed".
     *
     * `listObjects()` cannot tell those apart (it returns `[]` on failure). A
     * reconciliation sweep MUST use this variant: treating a permission or
     * network failure as an empty listing would report every DB row as a
     * missing object and could trigger destructive clean-up.
     *
     * @return array<int,string>|null null when the backend could not be listed
     */
    public function listObjectsOrFail(string $prefix = ''): ?array
    {
        try {
            return collect($this->disk()->files($this->sanitizeKey($prefix), true))->values()->all();
        } catch (\Throwable $e) {
            Log::warning('R2 listObjects failed', ['prefix' => $prefix, 'error' => $this->safeErr($e)]);
            return null;
        }
    }

    /**
     * Orphan-file cleanup helper. Returns object keys under `$prefix` that are
     * NOT in `$knownKeys` (DB-referenced). Caller decides + deletes; no
     * production data is removed here automatically.
     *
     * @param array<string> $knownKeys
     * @return array<string>
     */
    public function orphanKeys(array $knownKeys, string $prefix = ''): array
    {
        $known = array_fill_keys(array_map(fn ($k) => $this->sanitizeKey((string) $k), $knownKeys), true);
        return array_values(array_filter(
            $this->listObjects($prefix),
            fn ($k) => !isset($known[$this->sanitizeKey((string) $k)])
        ));
    }

    /** Read-only connectivity probe; no secrets output, no object writes. */
    public function checkConnectivity(string $probeKey = '__tth_r2_connectivity_probe__'): bool
    {
        try {
            // `exists` returns false for missing object; reaching storage without
            // throwing proves bucket/auth connectivity. Not config-load proof.
            $this->disk()->exists($this->sanitizeKey($probeKey));
            return true;
        } catch (\Throwable $e) {
            Log::warning('R2 connectivity failed', ['error' => $this->safeErr($e)]);
            return false;
        }
    }

    /** No permanent public URL. Optional short-lived signed URL (never permanent public). */
    public function temporaryUrl(string $key, int $minutes = 5): ?string
    {
        try {
            return $this->disk()->temporaryUrl($this->sanitizeKey($key), now()->addMinutes($minutes));
        } catch (\Throwable $e) {
            Log::warning('R2 temporaryUrl failed', ['key_prefix' => $this->prefixOf($key), 'error' => $this->safeErr($e)]);
            return null;
        }
    }

    private function sanitizeKey(string $key): string
    {
        $key = str_replace('\\', '/', $key);
        $key = trim($key, '/');
        // remove any `..` traversal segments
        $parts = array_values(array_filter(explode('/', $key), fn ($p) => $p !== '' && $p !== '.' && $p !== '..'));
        return implode('/', array_map(fn ($p) => $this->sanitizeSegment($p), $parts));
    }

    private function sanitizeSegment(string $s): string
    {
        $s = str_replace(["\0", '/', '\\'], '', trim($s));
        // strip leading dots + `..`
        while (str_starts_with($s, '.')) {
            $s = substr($s, 1);
        }
        return $s === '..' ? '' : $s;
    }

    private function sanitizeRelative(string $rel): string
    {
        return $this->sanitizeKey($rel);
    }

    private function prefixOf(string $key): string
    {
        $parts = explode('/', $key);
        array_pop($parts);
        return implode('/', array_slice($parts, 0, 3)); // e.g. agency/{id}/{kind}
    }

    private function safeErr(\Throwable $e): string
    {
        // No secrets in logs. Keep class + sanitized message (strip potential tokens).
        $msg = preg_replace('/(secret|key|token|password)=\S+/i', '$1=***', $e->getMessage() ?? '');
        return get_class($e) . ': ' . mb_substr((string) $msg, 0, 200);
    }
}
