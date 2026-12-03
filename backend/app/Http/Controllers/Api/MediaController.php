<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\MediaFile;
use App\Models\Property;
use App\Models\SystemSetting;
use App\Exceptions\DuplicateStorageReservationException;
use App\Exceptions\StorageQuotaExceededException;
use App\Services\AgencyStorageQuotaService;
use App\Services\MalwareScanner;
use App\Services\SecureFileStore;
use App\Support\PlanLimits;
use App\Support\UploadSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Agency media studio.
 *
 * Uploaded bytes live on the private `documents` disk; delivery happens only
 * through controller endpoints that check the `visibility` flag:
 *  - public media  â†’ GET /api/media/{id}/file (no auth, public media only)
 *  - private media â†’ GET /api/agency/media/{id}/file (auth + agency scope)
 */
class MediaController extends Controller
{
    use AuthorizesApi;

    private const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    private const VIDEO_EXT = ['mp4', 'mov', 'webm', 'mkv'];

    public function index(Request $request)
    {
        $agencyId = $this->requireAgency($request);
        $this->requireAny($request, ['manage_media', 'upload_media', 'properties.view', 'view_properties']);

        $query = MediaFile::where('agency_id', $agencyId);

        if ($request->filled('folder')) {
            $query->where('folder', $request->folder);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('visibility')) {
            $query->where('visibility', $request->visibility);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('property_id')) {
            $query->where('property_id', $request->property_id);
        }
        if ($request->filled('search')) {
            $s = addcslashes((string) $request->search, '%_\\');
            $query->where(function ($q) use ($s) {
                $q->where('title', 'like', "%{$s}%")
                    ->orWhere('folder', 'like', "%{$s}%");
            });
        }

        $page = $query->orderByDesc('created_at')
            ->paginate(min((int) $request->get('per_page', 24), 100));

        $page->through(function (MediaFile $m) use ($request) {
            $payload = $m->toArray();
            $payload['file_url'] = $m->visibility === 'public'
                ? '/api/media/' . $m->id . '/file'
                : '/api/agency/media/' . $m->id . '/file';
            $payload['can_edit'] = $this->can($request, 'manage_media')
                || $this->can($request, 'upload_media');
            return $payload;
        });

        return response()->json([
            'success' => true,
            'media' => $page->items(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * POST /api/agency/media — upload a file or register an external URL.
     * Multipart `file` OR json `url`.
     *
     * Uploaded bytes run the SAME content-security pipeline as the vault
     * (extension allowlist, sniffed MIME, magic bytes, malware scan) and are
     * written encrypted-at-rest through the SecureFileStore. External URLs
     * must be HTTPS public hosts — `deliver()` refuses to redirect to
     * anything else.
     */
    public function store(Request $request, MalwareScanner $scanner, AgencyStorageQuotaService $storageQuota)
    {
        $agencyId = $this->requireAgency($request);
        $this->requireAny($request, ['manage_media', 'upload_media']);

        $maxMb = (int) SystemSetting::get('storage.max_upload_mb', 25);

        $request->validate([
            'file' => 'nullable|file|max:' . ($maxMb * 1024),
            'url' => [
                'nullable', 'string', 'max:2048',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (is_string($value) && $value !== '' && !UploadSecurity::isAllowedExternalUrl($value)) {
                        $fail('Only HTTPS links to public hosts are allowed.');
                    }
                },
            ],
            'title' => 'required|string|max:255',
            'folder' => 'nullable|string|max:60',
            'type' => 'nullable|in:image,video,document,banner,brochure,floor_plan',
            'visibility' => 'nullable|in:public,private',
            'property_id' => 'nullable|string|max:256',
            'description' => 'nullable|string|max:2000',
            'tags' => 'nullable|array|max:20',
            'tags.*' => 'string|max:40',
        ]);

        if (!$request->hasFile('file') && !$request->filled('url')) {
            return response()->json([
                'success' => false,
                'message' => 'Provide a file to upload or an external URL.',
            ], 422);
        }

        if ($request->filled('property_id')) {
            Property::where('agency_id', $agencyId)->where('id', $request->property_id)->firstOrFail();
        }

        $mediaId = 'med_' . bin2hex(random_bytes(8));
        $reservation = null;
        $written = false;
        $media = null;
        $visibility = $request->get('visibility', 'private');
        $type = $request->get('type');
        $storedPath = null;
        $originalName = null;
        $mimeType = null;
        $size = 0;
        $dimensions = null;
        $scanStatus = null;
        $scannedAt = null;

        try {
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $ext = strtolower($file->getClientOriginalExtension());

            $allExt = array_merge(self::IMAGE_EXT, self::VIDEO_EXT, ['pdf', 'doc', 'docx', 'xls', 'xlsx']);
            if (!in_array($ext, $allExt, true)) {
                return response()->json([
                    'success' => false,
                    'message' => "File type .{$ext} is not allowed.",
                ], 422);
            }

            // Content security: sniffed MIME blocklist + magic bytes — the
            // same gates the document vault applies. The browser-declared
            // type is never trusted.
            $check = UploadSecurity::evaluate($file, $allExt);
            if ($check['error'] !== null) {
                return $check['error'];
            }

            $scan = $scanner->scan($file->getRealPath());
            $scannerUnavailable = $scan->skipped || in_array('scan_unavailable', $scan->threats, true);

            if ($scannerUnavailable && config('malware.fail_closed', false)) {
                $this->quarantineRejected($request, $agencyId, $file, $check['ext'], 'scan_unavailable', $scan->threats);
                Log::warning('Media upload rejected: malware scanner unavailable (fail-closed)', [
                    'extension' => strtolower($file->getClientOriginalExtension()),
                    'agency_id' => $agencyId,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Malware scanner unavailable; upload rejected.',
                ], 422);
            }

            if (!$scannerUnavailable && !$scan->isClean && !$scan->skipped) {
                $this->quarantineRejected($request, $agencyId, $file, $check['ext'], 'infected', $scan->threats);
                Log::warning('Media upload rejected: malware detected', [
                    'extension' => strtolower($file->getClientOriginalExtension()),
                    'agency_id' => $agencyId,
                    'threats' => $scan->threats,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'File failed malware scan and was rejected.',
                ], 422);
            }

            $type = $type ?: (in_array($ext, self::VIDEO_EXT, true) ? 'video'
                : (in_array($ext, self::IMAGE_EXT, true) ? 'image' : 'document'));

            $kind = $request->filled('property_id') ? 'properties'
                : (in_array($ext, self::VIDEO_EXT, true) ? 'videos'
                : (in_array($ext, self::IMAGE_EXT, true) ? 'images' : 'documents'));
            $storedPath = 'agency/' . $agencyId . '/' . $kind . '/' . now()->format('Y/m') . '/' . $mediaId . '.' . $ext;

            // Backend-enforced agency quota. Reserve before writing; external
            // URLs (no agency bytes) are not counted. NOT inside a long DB txn.
            $size = max(0, (int) $file->getSize());
            $reservation = $storageQuota->reserve(
                $agencyId,
                $size,
                in_array($ext, self::VIDEO_EXT, true) ? AgencyStorageQuotaService::CATEGORY_VIDEO
                    : (in_array($ext, self::IMAGE_EXT, true) ? AgencyStorageQuotaService::CATEGORY_IMAGE
                    : ($type === 'banner' ? AgencyStorageQuotaService::CATEGORY_BANNER : AgencyStorageQuotaService::CATEGORY_MEDIA)),
                (string) ($request->header('Idempotency-Key') ?: $mediaId),
                'media.store',
                300,
                ['media_id' => $mediaId, 'size_bytes' => $size],
            );
            SecureFileStore::storeUpload('documents', $storedPath, $file);
            $written = true;

            $originalName = UploadSecurity::sanitizeOriginalName($file->getClientOriginalName());
            $mimeType = $check['mime'] ?: 'application/octet-stream';
            $scanStatus = $scan->isClean ? 'scanned_clean' : 'skipped';
            $scannedAt = $scan->isClean ? now() : null;

            if (str_starts_with((string) $mimeType, 'image/')) {
                $dims = @getimagesize($file->getRealPath());
                if ($dims) {
                    $dimensions = $dims[0] . 'x' . $dims[1];
                }
            }
        } else {
            $type = $type ?: 'image';
            $originalName = Str::slug($request->title);
        }

        $media = DB::transaction(function () use (
            $mediaId, $agencyId, $request, $type, $originalName, $storedPath, $mimeType, $size,
            $dimensions, $visibility, $scanStatus, $scannedAt, $storageQuota, $reservation
        ): MediaFile {
            $m = MediaFile::create([
                'id' => $mediaId,
                'agency_id' => $agencyId,
                'property_id' => $request->property_id,
                'folder' => $request->get('folder', 'General'),
                'title' => $request->title,
                'description' => $request->description,
                'type' => $type,
                'original_name' => $originalName,
                'stored_name' => $storedPath ? basename($storedPath) : null,
                'disk_path' => $storedPath,
                'url' => $request->url,
                'mime_type' => $mimeType,
                'size_bytes' => $size,
                'dimensions' => $dimensions,
                'visibility' => $visibility,
                'tags' => $request->tags,
                'status' => 'available',
                'scan_status' => $scanStatus,
                'scan_completed_at' => $scannedAt,
                'uploaded_by' => $request->user()->id,
            ]);
            $storageQuota->commitReservation($reservation);
            return $m;
        });
        } catch (StorageQuotaExceededException $e) {
            return response()->json([
                'success' => false,
                'code' => 'storage_quota_exceeded',
                'plan_limit_reached' => true,
                'storage_full' => true,
                'message' => 'Storage quota exceeded. Agency has ' . $e->remainingBytes() . ' bytes remaining; ' . $e->requestedBytes . ' bytes requested. No payment is required; contact a super admin to increase quota.',
                'limit_bytes' => $e->agencyStorageLimit,
                'used_bytes' => $e->agencyStorageUsed,
                'reserved_bytes' => $e->agencyStorageReserved,
                'remaining_bytes' => $e->remainingBytes(),
                'requested_bytes' => $e->requestedBytes,
            ], 402);
        } catch (DuplicateStorageReservationException $e) {
            return response()->json(['success' => false, 'code' => 'duplicate_request', 'message' => $e->getMessage()], 409);
        } catch (\Throwable $e) {
            if ($written && $storedPath) {
                try {
                    SecureFileStore::delete('documents', $storedPath);
                } catch (\Throwable $cleanupError) {
                    Log::critical('Media upload cleanup failed', ['exception' => get_class($cleanupError)]);
                }
            }
            $storageQuota->releaseReservation($reservation);
            throw $e;
        }

        $this->writeAudit($request, 'media.upload', $media->id, "Media added: {$media->title}", [
            'agency_id' => $agencyId,
            'entity_type' => 'media_file',
            'entity_id' => $media->id,
            'metadata' => ['visibility' => $visibility, 'type' => $type, 'size_bytes' => $size],
        ]);

        $payload = $media->toArray();
        $payload['file_url'] = $visibility === 'public'
            ? '/api/media/' . $media->id . '/file'
            : '/api/agency/media/' . $media->id . '/file';

        return response()->json([
            'success' => true,
            'message' => 'Media saved.',
            'media' => $payload,
        ], 201);
    }

    public function update(Request $request, string $id)
    {
        $agencyId = $this->requireAgency($request);
        $this->requireAny($request, ['manage_media', 'upload_media']);

        $media = MediaFile::where('agency_id', $agencyId)->findOrFail($id);

        $request->validate([
            'title' => 'sometimes|string|max:255',
            'folder' => 'sometimes|string|max:60',
            'visibility' => 'sometimes|in:public,private',
            'property_id' => 'nullable|string|max:256',
            'description' => 'nullable|string|max:2000',
            'tags' => 'nullable|array|max:20',
            'tags.*' => 'string|max:40',
        ]);

        if ($request->filled('property_id')) {
            Property::where('agency_id', $agencyId)->where('id', $request->property_id)->firstOrFail();
        }

        $media->fill($request->only(['title', 'folder', 'visibility', 'property_id', 'description', 'tags']));
        $media->save();

        $this->writeAudit($request, 'media.update', $media->id, "Media updated: {$media->title}", [
            'agency_id' => $agencyId,
            'entity_type' => 'media_file',
            'entity_id' => $media->id,
            'metadata' => ['fields' => array_keys($request->only(['title', 'folder', 'visibility', 'property_id', 'description', 'tags']))],
        ]);

        return response()->json(['success' => true, 'media' => $media]);
    }

    /**
     * POST /api/agency/media/{id}/sell — mark as sold.
     * No guessed cost price: profit is only computed when a real cost is given.
     */
    public function sell(Request $request, string $id)
    {
        $agencyId = $this->requireAgency($request);
        $this->requireAny($request, ['manage_media']);

        // Commerce gate: block sales while the subscription is inactive/expired.
        $agency = Agency::find($agencyId);
        if ($agency !== null && !PlanLimits::subscriptionActive($agency)) {
            return PlanLimits::subscriptionDenied();
        }

        $request->validate([
            'selling_price_pk' => 'required|numeric|min:0',
            'cost_price_pk' => 'nullable|numeric|min:0',
            'buyer_name' => 'required|string|max:255',
            'buyer_phone' => 'nullable|string|max:30',
            'buyer_national_id_masked' => 'nullable|string|max:40',
            'sold_at' => 'nullable|date',
        ]);

        $selling = (float) $request->selling_price_pk;
        $cost = $request->filled('cost_price_pk') ? (float) $request->cost_price_pk : null;

        $result = DB::transaction(function () use ($id, $agencyId, $request, $selling, $cost) {
            $media = MediaFile::where('agency_id', $agencyId)->lockForUpdate()->findOrFail($id);

            if ($media->status === 'sold') {
                return ['already_sold' => true];
            }

            $media->status = 'sold';
            $media->sold_at = $request->sold_at ? now()->parse($request->sold_at) : now();
            $media->sold_price_pk = $selling;
            $media->cost_price_pk = $cost;
            $media->profit_pk = $cost !== null ? max(0, $selling - $cost) : 0;
            $media->buyer_name = $request->buyer_name;
            $media->buyer_phone = $request->buyer_phone;
            $media->buyer_national_id_masked = $request->buyer_national_id_masked;
            $media->sold_by = $request->user()->name;
            $media->save();

            return ['media' => $media];
        });

        if (isset($result['already_sold'])) {
            return response()->json([
                'success' => false,
                'message' => 'This item is already marked as sold.',
            ], 422);
        }

        $media = $result['media'];

        $this->writeAudit($request, 'media.sell', $media->id, "Marked sold: {$media->title}", [
            'agency_id' => $agencyId,
            'entity_type' => 'media_file',
            'entity_id' => $media->id,
            'metadata' => [
                'selling_price_pk' => $selling,
                'cost_price_pk' => $cost,
                'profit_pk' => $media->profit_pk,
                'buyer' => $request->buyer_name,
            ],
        ]);

        return response()->json(['success' => true, 'message' => 'Marked as sold.', 'media' => $media]);
    }

    /** DELETE /api/agency/media/{id} — refuses while referenced by a live listing. */
    public function destroy(Request $request, string $id)
    {
        $agencyId = $this->requireAgency($request);
        $this->requireAny($request, ['manage_media']);

        $media = MediaFile::where('agency_id', $agencyId)->findOrFail($id);

        // Reference check: does any active listing in this agency use the file?
        $referenced = Property::where('agency_id', $agencyId)
            ->whereNull('deleted_at')
            ->where('images', 'like', '%' . $media->id . '%')
            ->exists();

        $fileUrl = $media->disk_path ? basename($media->disk_path) : null;
        if (!$referenced && $fileUrl) {
            $referenced = Property::where('agency_id', $agencyId)
                ->whereNull('deleted_at')
                ->where('images', 'like', '%' . $fileUrl . '%')
                ->exists();
        }

        if ($referenced) {
            return response()->json([
                'success' => false,
                'message' => 'This media is used by an active listing. Remove it from the listing first.',
            ], 409);
        }

        // Physical bytes first; release quota only after successful permanent
        // deletion. If storage delete fails, metadata + usage are retained.
        if ($media->disk_path) {
            try {
                if (!SecureFileStore::delete('documents', $media->disk_path)) {
                    return response()->json(['success' => false, 'message' => 'Could not delete media bytes; metadata retained; reconciliation required.'], 409);
                }
            } catch (\Throwable $e) {
                Log::warning('Media file delete failed', ['exception' => get_class($e)]);
                return response()->json(['success' => false, 'message' => 'Could not delete media bytes; metadata retained; reconciliation required.'], 409);
            }
        }

        $this->writeAudit($request, 'media.delete', $media->id, "Media deleted: {$media->title}", [
            'agency_id' => $agencyId,
            'entity_type' => 'media_file',
            'entity_id' => $media->id,
        ]);

        // Permanent deletion after bytes removed; quota recomputed from metadata.
        $media->forceDelete();

        return response()->json(['success' => true, 'message' => 'Media deleted.']);
    }

    /**
     * GET /api/agency/media/{id}/file — authenticated delivery of agency media
     * (used for visibility=private files).
     */
    public function file(Request $request, string $id)
    {
        $agencyId = $this->requireAgency($request);
        $this->requireAny($request, ['manage_media', 'upload_media', 'properties.view', 'view_properties']);

        $media = MediaFile::where('agency_id', $agencyId)->findOrFail($id);
        return $this->deliver($media);
    }

    /**
     * GET /api/media/{id}/file — public delivery of visibility=public media only.
     */
    public function publicFile(Request $request, string $id)
    {
        $media = MediaFile::where('id', $id)
            ->where('visibility', 'public')
            ->whereNull('deleted_at')
            ->firstOrFail();

        return $this->deliver($media);
    }

    private function deliver(MediaFile $media)
    {
        if ($media->disk_path) {
            // Lifecycle gate: media that has not cleared malware verification
            // (fail-open hold / infected holdover) never leaves the private
            // disk — neither privately nor publicly. Legacy rows recorded
            // before the scan lifecycle existed (scan_status = NULL) keep
            // streaming so historical content does not vanish.
            if ($media->scan_status !== null && $media->scan_status !== 'scanned_clean') {
                return response()->json([
                    'success' => false,
                    'message' => 'This media has not cleared malware verification yet.',
                ], 423);
            }

            // Authorised streaming through the SecureFileStore (decrypts
            // encrypted-at-rest bytes; header-safe disposition; nosniff).
            return SecureFileStore::response(
                'documents',
                $media->disk_path,
                $media->original_name ?: basename($media->disk_path),
                $media->mime_type ?: 'application/octet-stream',
                'inline'
            );
        }

        if ($media->url) {
            // The stored URL was validated at registration, but re-check on
            // every delivery (defence in depth): only HTTPS public hosts.
            if (!UploadSecurity::isAllowedExternalUrl($media->url)) {
                abort(410, 'External media URL is not allowed.');
            }

            return redirect()->away($media->url);
        }

        abort(410, 'File is no longer available.');
    }

    /**
     * Isolate a rejected media upload (infected / scanner-unavailable) on the
     * quarantine disk + visibility row, mirroring the vault behaviour.
     */
    private function quarantineRejected(
        Request $request,
        string $agencyId,
        $file,
        string $ext,
        string $reason,
        array $threats
    ): void {
        $qId = null;
        $qPath = null;

        try {
            $qId = 'qtn_' . bin2hex(random_bytes(8));
            $qPath = $agencyId . '/' . now()->format('Y/m') . '/' . $qId . '.' . $ext;

            SecureFileStore::storeUpload('quarantine', $qPath, $file);

            \App\Models\DocumentQuarantine::create([
                'id' => $qId,
                'agency_id' => $agencyId,
                'document_id' => null,
                'original_name' => UploadSecurity::sanitizeOriginalName($file->getClientOriginalName()),
                'stored_name' => basename($qPath),
                'disk_path' => $qPath,
                'mime_type' => @mime_content_type($file->getRealPath()) ?: 'application/octet-stream',
                'size_bytes' => (int) $file->getSize(),
                'checksum' => hash_file('sha256', $file->getRealPath()) ?: null,
                'reason' => $reason,
                'threats' => $threats,
                'uploaded_by' => $request->user()?->id,
                'created_at' => now(),
            ]);

            $this->writeAudit($request, 'media.quarantined', $qId,
                'Media upload quarantined (' . $reason . ')', [
                    'agency_id' => $agencyId,
                    'entity_type' => 'document_quarantine',
                    'entity_id' => $qId,
                    'metadata' => ['reason' => $reason, 'threats' => $threats],
                ]);
        } catch (\Throwable $e) {
            // Keep quarantine bytes discoverable by the retention purge: if
            // metadata was not committed, remove the just-written bytes. If
            // DB state is unknown, preserve them and log for reconciliation.
            $metadataExists = false;
            $metadataCheckFailed = false;
            try {
                $metadataExists = $qId !== null && \App\Models\DocumentQuarantine::whereKey($qId)->exists();
            } catch (\Throwable $metadataError) {
                $metadataCheckFailed = true;
            }

            if ($qPath !== null && !$metadataExists && !$metadataCheckFailed) {
                try {
                    $disk = Storage::disk('quarantine');
                    if ($disk->exists($qPath) && !$disk->delete($qPath)) {
                        Log::critical('Media quarantine bytes orphaned after metadata failure', [
                            'quarantine_id' => $qId,
                            'disk_path' => $qPath,
                        ]);
                    }
                } catch (\Throwable $cleanupError) {
                    Log::critical('Media quarantine cleanup failed after metadata failure', [
                        'quarantine_id' => $qId,
                        'disk_path' => $qPath,
                        'cleanup_exception' => get_class($cleanupError),
                    ]);
                }
            } elseif ($metadataCheckFailed) {
                Log::critical('Media quarantine metadata state unknown; bytes retained for reconciliation', [
                    'quarantine_id' => $qId,
                    'disk_path' => $qPath,
                ]);
            }

            Log::warning('Media quarantine write failed', ['exception' => get_class($e)]);
        }
    }
}

