<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Secure Document & Media Vault — the single gateway for writing private
 * bytes to disk and reading them back.
 *
 * Every write:
 *   - stores the file on a private disk (`documents` / `quarantine` — both
 *     outside the web root, never symlinked, `serve => false`),
 *   - encrypts it at rest with AES-256-GCM when vault encryption is enabled
 *     (App\Services\FileVaultCrypto),
 *   - never exposes the physical path: callers only keep the relative
 *     disk path in the database (hidden from API serialization).
 *
 * Every read:
 *   - goes through `response()` after the caller has authenticated the user,
 *     re-checked tenant scope + permissions, and written audit rows,
 *   - transparently decrypts (legacy plaintext keeps working).
 */
class SecureFileStore
{
    /** Encrypt-on-write for uploaded files. Returns the logical (plaintext) size. */
    public static function storeUpload(string $disk, string $path, UploadedFile $file): int
    {
        $plain = (string) file_get_contents($file->getRealPath());
        if ($plain === '' && filesize($file->getRealPath()) > 0) {
            throw new \RuntimeException('Failed to read uploaded file.');
        }
        $blob = FileVaultCrypto::enabled() ? FileVaultCrypto::encrypt($plain) : $plain;

        $path = self::preparePath($path);
        $storage = self::disk($disk);
        $written = $storage->put($path, $blob);
        if ($written === false || !$storage->exists($path)) {
            throw new \RuntimeException('Failed to write uploaded file to vault.');
        }

        return strlen($plain);
    }

    /** Copy raw (possibly plaintext) bytes onto a disk with vault encryption. */
    public static function putBytes(string $disk, string $path, string $plain): int
    {
        $blob = FileVaultCrypto::enabled() ? FileVaultCrypto::encrypt($plain) : $plain;
        $path = self::preparePath($path);
        $storage = self::disk($disk);
        $written = $storage->put($path, $blob);
        if ($written === false || !$storage->exists($path)) {
            throw new \RuntimeException('Failed to write bytes to vault.');
        }

        return strlen($plain);
    }

    /** Move bytes between disks (re-encrypting) — used by quarantine promotion. */
    public static function move(string $fromDisk, string $fromPath, string $toDisk, string $toPath): void
    {
        $fromPath = self::preparePath($fromPath);
        $toPath = self::preparePath($toPath);
        $from = self::disk($fromDisk);
        $to = self::disk($toDisk);

        if (!$from->exists($fromPath)) {
            throw new \RuntimeException('Source file missing for move.');
        }

        $plain = FileVaultCrypto::decrypt((string) $from->get($fromPath));
        $blob = FileVaultCrypto::enabled() ? FileVaultCrypto::encrypt($plain) : $plain;
        $written = $to->put($toPath, $blob);
        if ($written === false || !$to->exists($toPath)) {
            throw new \RuntimeException('Failed to write destination during move; source preserved.');
        }

        // Only delete source after destination verified. Failed source delete
        // leaves duplicate for reconciliation, never loses data; not false success.
        if (!$from->delete($fromPath) && $from->exists($fromPath)) {
            throw new \RuntimeException('Destination written; source cleanup failed; reconciliation required.');
        }
    }

    /** Read plaintext bytes transparently (decrypts when the envelope is present). */
    public static function get(string $disk, string $path): string
    {
        return FileVaultCrypto::decrypt((string) self::disk($disk)->get(self::preparePath($path)));
    }

    /** SHA-256 of the plaintext content (integrity checksum stored in DB). */
    public static function checksum(string $disk, string $path): ?string
    {
        $plain = self::get($disk, $path);

        return hash('sha256', $plain) ?: null;
    }

    /**
     * Scan bytes already stored in the vault through the malware scanner.
     * The scanner needs a real file path, so a temporary decrypted copy is
     * written to the OS temp dir and erased immediately afterwards — the
     * temp location is outside the web root and on the same machine.
     */
    public static function scanStored(string $disk, string $path, MalwareScanner $scanner): \App\Support\MalwareScanResult
    {
        $path = self::preparePath($path);
        $temp = tempnam(sys_get_temp_dir(), 'tthscan_');
        if ($temp === false) {
            return \App\Support\MalwareScanResult::skipped('clamav', 'temp_file_unavailable');
        }

        $written = file_put_contents($temp, self::get($disk, $path));
        if ($written === false) {
            @unlink($temp);

            return \App\Support\MalwareScanResult::skipped('clamav', 'temp_write_failed');
        }

        try {
            return $scanner->scan($temp);
        } finally {
            @unlink($temp);
        }
    }

    /**
     * Authorised streaming response. Call ONLY after the caller has:
     * authenticated the user, re-checked agency scope + record-level
     * permissions, and written the access-log / audit rows.
     *
     * Headers: server-verified Content-Type, nosniff, and a CRLF-safe
     * Content-Disposition (Laravel builds it from the $disposition argument;
     * the name is pre-sanitised so a hostile filename can never split the
     * header).
     */
    public static function response(
        string $disk,
        string $path,
        string $downloadName,
        string $mime,
        string $disposition
    ): StreamedResponse|JsonResponse {
        $path = self::preparePath($path);
        $storageDisk = self::resolveDisk($disk);

        // An R2 (or local) outage must not become an unhandled 500. Distinguish
        // a genuinely missing object (410) from a storage failure (503) so the
        // caller never reports a false-success download or false metadata state.
        try {
            if (!Storage::disk($storageDisk)->exists($path)) {
                Log::warning('Vault file missing on disk', ['disk' => $storageDisk, 'path_len' => strlen($path)]);

                return response()->json([
                    'success' => false,
                    'message' => 'File is no longer available on storage.',
                ], 410);
            }
        } catch (\Throwable $e) {
            Log::warning('Vault storage unavailable during download', [
                'disk' => $storageDisk,
                'exception' => get_class($e),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'File storage is temporarily unavailable.',
            ], 503);
        }

        $safeName = self::safeDispositionName($downloadName);

        return response()->streamDownload(
            function () use ($storageDisk, $path) {
                echo FileVaultCrypto::decrypt((string) Storage::disk($storageDisk)->get($path));
            },
            $safeName,
            [
                'Content-Type' => $mime ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
                'Pragma' => 'no-cache',
            ],
            $disposition === 'inline' ? 'inline' : 'attachment'
        );
    }

    /** Resolve logical `documents` to configured private backend (`documents` or `r2`). */
    public static function resolveDisk(string $disk): string
    {
        if ($disk === 'documents') {
            $configured = config('filesystems.agency_documents_disk', 'documents');
            // Allowlist: a typo must NEVER silently route agency files to an
            // unintended (possibly public) disk. Fall back to the private local
            // vault. R2 remains opt-in and private.
            return in_array($configured, ['documents', 'r2'], true) ? $configured : 'documents';
        }

        return $disk;
    }

    public static function disk(string $disk): Filesystem
    {
        return Storage::disk(self::resolveDisk($disk));
    }

    public static function exists(string $disk, string $path): bool
    {
        try {
            return self::disk($disk)->exists(self::preparePath($path));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Safe physical object key; no traversal, NUL, backslash, absolute path. */
    public static function preparePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = trim($path, '/');
        if ($path === '' || str_contains($path, "\0")) {
            throw new \RuntimeException('Invalid empty storage path.');
        }

        $parts = explode('/', $path);
        $safe = [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue; // collapse repeated slashes; leading slash already trimmed
            }
            if ($part === '.' || $part === '..') {
                throw new \RuntimeException('Unsafe storage path.');
            }
            $safe[] = $part;
        }
        if ($safe === []) {
            throw new \RuntimeException('Invalid empty storage path.');
        }

        return implode('/', $safe);
    }

    /** Delete one object; returns true if gone/absent; no metadata assumptions. */
    public static function delete(string $disk, string $path): bool
    {
        try {
            $storage = self::disk($disk);
            $path = self::preparePath($path);
            if (!$storage->exists($path)) {
                return true;
            }
            $ok = $storage->delete($path);
            return $ok !== false && !$storage->exists($path);
        } catch (\Throwable $e) {
            Log::warning('Storage delete failed', ['exception' => get_class($e)]);
            return false;
        }
    }

    /** Strip header-breaking characters (CR/LF/control/quotes) from a filename. */
    public static function safeDispositionName(string $name): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F"\\\\]/', '_', $name) ?? 'download';

        return $clean !== '' ? mb_substr($clean, 0, 200) : 'download';
    }
}
