<?php

namespace App\Services;

use App\Exceptions\DuplicateStorageReservationException;
use App\Exceptions\StorageQuotaExceededException;
use App\Models\Agency;
use App\Models\AgencyStorageQuota;
use App\Models\AgencyStorageReservation;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\MediaFile;
use App\Support\PlanLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Centralized, backend-enforced agency storage quota.
 *
 * Default: every agency receives 2GB free = 2,147,483,648 bytes.
 *
 * Actual usage = logical plaintext bytes recorded in `documents.size_bytes`
 * + `document_versions.size_bytes` + `media_files.size_bytes`, including
 * trashed-but-retained document/media bytes (released only on permanent
 * deletion), across documents, document versions, property media, images,
 * videos and banners. Quarantine-only rejected malware uploads
 * (`document_quarantines`) and platform-level public maps are not agency
 * storage. `storage_mb=0` legacy "unlimited" is NOT treated as unlimited for
 * the 2GB default; explicit `storage_limit_bytes=-1` or `is_unlimited` (super
 * admin) is required for unlimited. `storage_mb`/`storage_limit_bytes` in
 * `SubscriptionPlan::limits` / `AgencySubscription::limits_override` are
 * preserved; `agency_storage_quotas` row overrides.
 *
 * Concurrency:
 *   - `reserve()` runs in a MySQL transaction and `SELECT ... FOR UPDATE` locks
 *     the agency row, serializing concurrent uploads for the agency.
 *   - it inserts an `agency_storage_reservations` row with unique `token`.
 *   - active reservations count against remaining quota; expired reservations
 *     are released; `committed` / `released` do not count.
 *   - caller writes file bytes OUTSIDE the DB transaction (no long transaction
 *     around slow storage), then in one DB transaction inserts metadata and
 *     `commitReservation()`; on any failure caller deletes written bytes and
 *     `releaseReservation()`.
 *   - `reserve()` never holds long transaction during external object storage.
 */
class AgencyStorageQuotaService
{
    /** 2GB free per agency. */
    public const DEFAULT_LIMIT_BYTES = 2147483648;
    /** Requirement alias. */
    public const AGENCY_STORAGE_QUOTA_BYTES = self::DEFAULT_LIMIT_BYTES;

    public const CATEGORY_DOCUMENT = 'document';
    public const CATEGORY_VERSION = 'version';
    public const CATEGORY_PROPERTY = 'property';
    public const CATEGORY_IMAGE = 'image';
    public const CATEGORY_VIDEO = 'video';
    public const CATEGORY_MEDIA = 'media';
    public const CATEGORY_BANNER = 'banner';

    /** Effective limit in bytes; null = explicitly unlimited. Default = 2GB. */
    public function limitBytes(Agency $agency): ?int
    {
        $quota = AgencyStorageQuota::where('agency_id', $agency->id)->first();
        if ($quota !== null) {
            if ($quota->is_unlimited) {
                return null;
            }
            if ($quota->limit_bytes !== null) {
                return max(0, (int) $quota->limit_bytes);
            }
        }

        $limits = $agency->limits();

        // `storage_limit_bytes` key (not `storage_mb=0`) controls bytes.
        if (array_key_exists('storage_limit_bytes', $limits) && $limits['storage_limit_bytes'] !== null) {
            $v = (int) $limits['storage_limit_bytes'];
            if ($v === -1) {
                return null; // explicit unlimited override
            }
            return max(0, $v);
        }

        // Preserve existing plan/override semantics: positive storage_mb raises
        // quota; `storage_mb=0` is NOT unlimited for the 2GB default free plan.
        if (array_key_exists('storage_mb', $limits) && is_numeric($limits['storage_mb']) && (int) $limits['storage_mb'] > 0) {
            return max(0, (int) $limits['storage_mb']) * 1024 * 1024;
        }

        return self::DEFAULT_LIMIT_BYTES;
    }

    /** Actual stored bytes currently in agency file metadata. */
    public function usedBytes(string $agencyId): int
    {
        return $this->usedBreakdown($agencyId)['total_bytes'];
    }

    /** @return array{document_bytes:int,version_bytes:int,media_bytes:int,total_bytes:int} */
    public function usedBreakdown(string $agencyId): array
    {
        $documentBytes = max(0, (int) Document::withTrashed()->where('agency_id', $agencyId)->sum('size_bytes'));

        // storeVersion records current version referencing same object as
        // `documents`; count `documents.size_bytes` + non-current versions only.
        $versionBytes = max(0, (int) DocumentVersion::query()
            ->whereIn('document_id', Document::withTrashed()->where('agency_id', $agencyId)->select('id'))
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('documents as current_doc')
                    ->whereColumn('current_doc.id', 'document_versions.document_id')
                    ->whereColumn('current_doc.version', 'document_versions.version');
            })
            ->sum('size_bytes'));

        $mediaBytes = max(0, (int) MediaFile::withTrashed()->where('agency_id', $agencyId)->sum('size_bytes'));

        $total = max(0, $documentBytes + $versionBytes + $mediaBytes);

        return [
            'document_bytes' => $documentBytes,
            'version_bytes' => $versionBytes,
            'media_bytes' => $mediaBytes,
            'total_bytes' => $total,
        ];
    }

    /** Active, unexpired reserved bytes. */
    public function reservedBytes(string $agencyId): int
    {
        return max(0, (int) AgencyStorageReservation::query()
            ->where('agency_id', $agencyId)
            ->where('status', AgencyStorageReservation::STATUS_ACTIVE)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->sum('bytes'));
    }

    public function remainingBytes(Agency $agency): ?int
    {
        $limit = $this->limitBytes($agency);
        if ($limit === null) {
            return null;
        }

        return max(0, $limit - $this->usedBytes($agency->id) - $this->reservedBytes($agency->id));
    }

    public function wouldExceed(?int $limit, int $used, int $reserved, int $requested): bool
    {
        if ($limit === null) {
            return false;
        }

        return max(0, $used) + max(0, $reserved) + max(0, $requested) > max(0, $limit);
    }

    /** @return array<string,mixed> */
    public function usage(Agency $agency): array
    {
        $breakdown = $this->usedBreakdown($agency->id);
        $used = $breakdown['total_bytes'];
        $reserved = $this->reservedBytes($agency->id);
        $limit = $this->limitBytes($agency);
        $unlimited = $limit === null;
        $effective = $used + $reserved;
        $remaining = $unlimited ? null : max(0, $limit - $effective);
        $percentage = $unlimited ? null : ($limit === 0 ? 100.0 : round(min(100, max(0, $effective / $limit * 100)), 2));

        return [
            'agency_id' => $agency->id,
            // totals
            'total_storage_limit_bytes' => $limit,
            'total_storage_used_bytes' => $used,
            'total_storage_reserved_bytes' => $reserved,
            'total_storage_remaining_bytes' => $remaining,
            'total_storage_usage_percentage' => $percentage,
            // aliases required by API consumers
            'limit_bytes' => $limit,
            'used_bytes' => $used,
            'reserved_bytes' => $reserved,
            'remaining_bytes' => $remaining,
            'usage_percentage' => $percentage,
            'storage_bytes' => $used,
            'unlimited' => $unlimited,
            'storage_full' => $unlimited ? false : $remaining === 0,
            'default_quota_bytes' => self::DEFAULT_LIMIT_BYTES,
            'quota_source' => 'agency_storage_quotas + SubscriptionPlan::limits + AgencySubscription::limits_override + default_2gb',
            // files/categories contributing to usage
            'categories' => [
                'documents' => $breakdown['document_bytes'],
                'document_versions' => $breakdown['version_bytes'],
                'media' => $breakdown['media_bytes'],
                'properties' => $breakdown['media_bytes'], // property uploads are stored as agency media
                'images' => (int) MediaFile::withTrashed()->where('agency_id', $agency->id)->where('type', 'image')->sum('size_bytes'),
                'videos' => (int) MediaFile::withTrashed()->where('agency_id', $agency->id)->where('type', 'video')->sum('size_bytes'),
                'documents_media' => (int) MediaFile::withTrashed()->where('agency_id', $agency->id)->where('type', 'document')->sum('size_bytes'),
                'banners' => (int) MediaFile::withTrashed()->where('agency_id', $agency->id)->where('type', 'banner')->sum('size_bytes'),
            ],
            // `PlanLimits` output preserved for existing callers
            'plan_limits' => PlanLimits::usage($agency),
            'monitoring_only' => false,
        ];
    }

    /**
     * Atomically reserve `$bytes` for an upload. Throws StorageQuotaExceeded
     * if `used + active_reserved + requested > limit`. No long transaction
     * around slow storage; only DB reservation is transactional.
     */
    public function reserve(
        string $agencyId,
        int $bytes,
        string $category = self::CATEGORY_DOCUMENT,
        ?string $token = null,
        string $source = 'secure_upload',
        int $ttlSeconds = 300,
        ?array $meta = null,
    ): AgencyStorageReservation {
        $bytes = max(0, $bytes);
        $rawToken = $token !== null && trim($token) !== '' ? trim($token) : (string) Str::uuid();
        // `token` unique per agency; tenant scoping prevents cross-agency
        // idempotency-key collisions; bound length.
        $token = mb_substr($agencyId . ':' . $rawToken, 0, 128);

        return DB::transaction(function () use ($agencyId, $bytes, $category, $token, $source, $ttlSeconds, $meta) {
            // Serialize per agency. Lock agency row, not just counter.
            $agency = Agency::whereKey($agencyId)->lockForUpdate()->firstOrFail();

            $this->cleanupExpiredReservationsLocked($agencyId);

            $used = $this->usedBytes($agencyId);
            $reserved = $this->reservedBytes($agencyId);
            $limit = $this->limitBytes($agency);

            if ($this->wouldExceed($limit, $used, $reserved, $bytes)) {
                throw new StorageQuotaExceededException(
                    'Storage quota exceeded. Agency has ' . max(0, ($limit ?? 0) - $used - $reserved) . ' bytes remaining; ' . $bytes . ' bytes requested.',
                    $limit ?? 0,
                    $used,
                    $reserved,
                    $bytes,
                );
            }

            // Idempotent token: a retry does NOT reserve twice. Active or
            // committed token returns existing reservation; released/expired
            // token may be retried safely. Unique DB constraint is final guard.
            $existing = AgencyStorageReservation::where('token', $token)->first();
            if ($existing !== null && $existing->agency_id === $agencyId) {
                if ($existing->isActive()) {
                    return $existing;
                }
                if ($existing->status === AgencyStorageReservation::STATUS_COMMITTED) {
                    throw new DuplicateStorageReservationException('Duplicate upload token; reservation already committed. No additional storage reserved.');
                }
                // released/expired: retry reserves fresh after re-check above.
                $existing->status = AgencyStorageReservation::STATUS_ACTIVE;
                $existing->bytes = $bytes;
                $existing->category = mb_substr($category, 0, 32);
                $existing->source = $source === '' ? null : mb_substr($source, 0, 64);
                $existing->expires_at = now()->addSeconds(max(60, $ttlSeconds));
                $existing->released_at = null;
                $existing->committed_at = null;
                $existing->meta = $meta;
                $existing->save();
                return $existing->fresh();
            }

            return AgencyStorageReservation::create([
                'id' => (string) Str::uuid(),
                'agency_id' => $agencyId,
                'token' => $token,
                'bytes' => $bytes,
                'category' => mb_substr($category, 0, 32),
                'status' => AgencyStorageReservation::STATUS_ACTIVE,
                'source' => $source === '' ? null : mb_substr($source, 0, 64),
                'expires_at' => now()->addSeconds(max(60, $ttlSeconds)),
                'meta' => $meta,
            ]);
        });
    }

    /**
     * Mark reservation committed after file metadata + bytes are persisted.
     *
     * Safety: an expired/released reservation must never be committed blindly.
     * If another request consumed the capacity while this upload was in flight,
     * re-validation fails here (inside the caller's metadata transaction), so
     * the metadata rolls back and the caller deletes the bytes + releases the
     * reservation. No false-success metadata and no over-quota usage.
     */
    public function commitReservation(AgencyStorageReservation|string|null $reservation): void
    {
        $id = $reservation instanceof AgencyStorageReservation ? $reservation->id : $reservation;
        if ($id === null || $id === '') {
            return;
        }

        $row = AgencyStorageReservation::whereKey($id)->first();
        if ($row === null) {
            throw new \RuntimeException('Storage reservation is missing; upload cannot be committed safely.');
        }

        if ($row->status === AgencyStorageReservation::STATUS_COMMITTED) {
            throw new DuplicateStorageReservationException('Duplicate upload token; reservation already committed. No additional storage reserved.');
        }

        if (!$row->isActive()) {
            throw new StorageQuotaExceededException(
                'Storage reservation expired or was released before commit; upload rejected.',
                self::DEFAULT_LIMIT_BYTES,
                $this->usedBytes($row->agency_id),
                $this->reservedBytes($row->agency_id),
                (int) $row->bytes,
            );
        }

        $bytes = max(0, (int) $row->bytes);
        $agency = Agency::whereKey($row->agency_id)->first();
        $limit = $agency !== null ? $this->limitBytes($agency) : self::DEFAULT_LIMIT_BYTES;
        // The caller has already persisted this reservation's metadata inside
        // its transaction, so `used` INCLUDES the bytes this reservation just
        // accounted for; the reservation itself is still counted as active, hence
        // the subtraction. Re-validate exactly once: post-commit usage
        // (used + other active reservations) must still fit the agency limit.
        $otherReserved = max(0, $this->reservedBytes($row->agency_id) - $bytes);
        $used = $this->usedBytes($row->agency_id);

        if ($this->wouldExceed($limit, $used, $otherReserved, 0)) {
            throw new StorageQuotaExceededException(
                'Storage quota changed while the upload was in progress; upload rejected.',
                $limit ?? self::DEFAULT_LIMIT_BYTES,
                $used,
                $otherReserved,
                $bytes,
            );
        }

        $row->status = AgencyStorageReservation::STATUS_COMMITTED;
        $row->committed_at = now();
        $row->save();
    }

    /** Release a reservation on failed upload / rejected scan. Never goes negative. */
    public function releaseReservation(AgencyStorageReservation|string|null $reservation): void
    {
        $id = $reservation instanceof AgencyStorageReservation ? $reservation->id : $reservation;
        if ($id === null || $id === '') {
            return;
        }

        $row = AgencyStorageReservation::whereKey($id)->first();
        if ($row === null) {
            return;
        }
        if (!$row->isActive()) {
            return; // already committed/released/expired; idempotent
        }

        $row->status = AgencyStorageReservation::STATUS_RELEASED;
        $row->released_at = now();
        $row->save();
    }

    /** Release expired active reservations; safe under agency lock. */
    private function cleanupExpiredReservationsLocked(string $agencyId): void
    {
        AgencyStorageReservation::where('agency_id', $agencyId)
            ->where('status', AgencyStorageReservation::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update([
                'status' => AgencyStorageReservation::STATUS_EXPIRED,
                'released_at' => now(),
            ]);
    }

    /** Public reconciliation. No negative counters; metadata is source of truth. */
    public function reconcile(Agency|string $agency): array
    {
        $agency = $agency instanceof Agency ? $agency : Agency::whereKey($agency)->firstOrFail();
        $agencyId = $agency->id;

        $this->cleanupExpiredReservationsLocked($agencyId); // safe no-op if not locked

        $breakdown = $this->usedBreakdown($agencyId);
        $metadataStorageBytes = $breakdown['total_bytes'];
        $planLimitsBytes = (int) (PlanLimits::usage($agency)['storage_bytes'] ?? 0);
        $activeReserved = $this->reservedBytes($agencyId);
        $limit = $this->limitBytes($agency);

        $expired = AgencyStorageReservation::where('agency_id', $agencyId)->where('status', AgencyStorageReservation::STATUS_EXPIRED)->count();
        $released = AgencyStorageReservation::where('agency_id', $agencyId)->where('status', AgencyStorageReservation::STATUS_RELEASED)->count();
        $committed = AgencyStorageReservation::where('agency_id', $agencyId)->where('status', AgencyStorageReservation::STATUS_COMMITTED)->count();

        return [
            'agency_id' => $agencyId,
            'metadata_storage_bytes' => $metadataStorageBytes,
            'plan_limits_storage_bytes' => $planLimitsBytes,
            'active_reserved_bytes' => $activeReserved,
            'limit_bytes' => $limit,
            'remaining_bytes' => $limit === null ? null : max(0, $limit - $metadataStorageBytes - $activeReserved),
            'document_bytes' => $breakdown['document_bytes'],
            'version_bytes' => $breakdown['version_bytes'],
            'media_bytes' => $breakdown['media_bytes'],
            'expired_reservations' => $expired,
            'released_reservations' => $released,
            'committed_reservations' => $committed,
            'negative_usage' => false,
            'over_quota' => $limit !== null && ($metadataStorageBytes + $activeReserved) > $limit,
            'inconsistent' => $metadataStorageBytes !== $planLimitsBytes || $expired > 0,
        ];
    }

    /** Super-admin quota update. `null`+not unlimited = default; 0 = no storage; NOT zero=unlimited. */
    public function updateAdminQuota(string $agencyId, ?int $limitBytes, bool $isUnlimited, ?int $updatedBy = null, ?string $note = null): AgencyStorageQuota
    {
        return DB::transaction(function () use ($agencyId, $limitBytes, $isUnlimited, $updatedBy, $note) {
            Agency::whereKey($agencyId)->lockForUpdate()->firstOrFail();
            $existing = AgencyStorageQuota::where('agency_id', $agencyId)->lockForUpdate()->first();

            $data = [
                'limit_bytes' => $limitBytes !== null ? max(0, $limitBytes) : null,
                'is_unlimited' => $isUnlimited,
                'updated_by' => $updatedBy,
            ];

            if ($existing === null) {
                return AgencyStorageQuota::create(['agency_id' => $agencyId] + $data);
            }

            $existing->fill($data);
            $existing->save();
            return $existing->fresh();
        });
    }
}
