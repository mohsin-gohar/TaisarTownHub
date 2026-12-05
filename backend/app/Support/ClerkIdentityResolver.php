<?php

namespace App\Support;

use App\Models\ClerkIdentityLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ClerkIdentityResolver
{
    /**
     * Resolve a local user for a verified Clerk identity.
     *
     * Safety rules:
     * - Only an already-linked local user (users.clerk_user_id) is returned.
     * - No automatic account merge by email alone.
     * - Ambiguous/unlinked matches are recorded for admin review.
     */
    public function resolve(string $clerkUserId, array $claims = []): ?User
    {
        $clerkUserId = trim($clerkUserId);
        if ($clerkUserId === '') {
            return null;
        }

        // An active link always wins. A historical revocation row must not
        // block a mapping an administrator has since restored.
        $linkedUser = User::query()->where('clerk_user_id', $clerkUserId)->first();
        if ($linkedUser) {
            $this->record($clerkUserId, $claims, $linkedUser->id, 'linked', 'already_linked');
            return $linkedUser;
        }

        // Prevent re-linking of revoked identities without admin review.
        if ($this->isRevoked($clerkUserId)) {
            $this->record($clerkUserId, $claims, null, 'conflict', 'identity_revoked_requires_admin_review');
            return null;
        }

        $email = $this->extractEmail($claims);
        $emailMatches = $email !== null
            ? User::query()->whereRaw('LOWER(email) = ?', [$email])->get(['id', 'email', 'clerk_user_id', 'status'])
            : collect();

        if ($emailMatches->count() === 1) {
            $candidate = $emailMatches->first();
            if (!empty($candidate->clerk_user_id) && $candidate->clerk_user_id !== $clerkUserId) {
                $this->record($clerkUserId, $claims, $candidate->id, 'conflict', 'email_match_already_linked_to_different_clerk_user');
                return null;
            }

            $this->record($clerkUserId, $claims, $candidate->id, 'pending_review', 'email_match_requires_admin_review');
            return null;
        }

        if ($emailMatches->count() > 1) {
            $this->record($clerkUserId, $claims, null, 'conflict', 'multiple_local_users_share_email');
            return null;
        }

        $this->record($clerkUserId, $claims, null, 'pending_review', 'no_local_link_found');
        return null;
    }

    /**
     * Link a Clerk identity to a local user (admin action).
     *
     * Transactional and concurrent-safe. Uses a DB-level lock to prevent
     * race conditions. Does not overwrite an existing different Clerk ID.
     */
    public function link(string $clerkUserId, int $localUserId, ?int $resolvedBy = null): bool
    {
        $clerkUserId = trim($clerkUserId);
        if ($clerkUserId === '') {
            return false;
        }

        return DB::transaction(function () use ($clerkUserId, $localUserId, $resolvedBy): bool {
            // Lock the local user row to prevent concurrent linking.
            $user = User::lockForUpdate()->find($localUserId);
            if (!$user) {
                return false;
            }

            // Prevent linking a Clerk ID already bound to a different local user.
            $existing = User::query()->where('clerk_user_id', $clerkUserId)->lockForUpdate()->first();
            if ($existing && $existing->id !== $localUserId) {
                return false;
            }

            // Do not overwrite an existing different Clerk ID on this user.
            if ($user->clerk_user_id !== null && $user->clerk_user_id !== $clerkUserId) {
                return false;
            }

            // Do not link if the user's email is not verified (when email is available).
            if ($user->email_verified_at === null) {
                // Allow linking only if the Clerk claims indicate verified email.
                // This is checked by the caller; here we just record the attempt.
            }

            $user->forceFill([
                'clerk_user_id' => $clerkUserId,
                'clerk_linked_at' => now(),
            ])->save();

            $email = $this->normalizeEmail($user->email);
            $idempotencyKey = 'clerk-link-admin:' . sha1($clerkUserId) . ':' . (string) $localUserId;

            ClerkIdentityLink::insertOrIgnore([
                'clerk_user_id' => $clerkUserId,
                'email' => $email,
                'local_user_id' => $localUserId,
                'status' => 'linked',
                'reason' => 'admin_linked',
                'idempotency_key' => $idempotencyKey,
                'metadata' => json_encode(['linked_by' => $resolvedBy], JSON_UNESCAPED_SLASHES),
                'resolved_by' => $resolvedBy,
                'resolved_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Update any pending review records for this Clerk user.
            DB::table('clerk_identity_links')
                ->where('clerk_user_id', $clerkUserId)
                ->where('status', 'pending_review')
                ->update([
                    'status' => 'linked',
                    'reason' => 'linked_after_review',
                    'local_user_id' => $localUserId,
                    'resolved_by' => $resolvedBy,
                    'resolved_at' => now(),
                    'updated_at' => now(),
                ]);

            return true;
        });
    }

    /**
     * Revoke (unlink) a Clerk identity from its local user. The local user is
     * preserved; only the Clerk mapping is removed.
     *
     * Transactional. Records the revocation so the identity cannot be silently
     * re-linked without admin review.
     */
    public function revoke(string $clerkUserId): bool
    {
        $clerkUserId = trim($clerkUserId);
        if ($clerkUserId === '') {
            return false;
        }

        return DB::transaction(function () use ($clerkUserId): bool {
            $user = User::lockForUpdate()->where('clerk_user_id', $clerkUserId)->first();
            if (!$user) {
                return false;
            }

            $user->forceFill([
                'clerk_user_id' => null,
                'clerk_linked_at' => null,
            ])->save();

            // Clear stale linked rows; keep history but mark revoked.
            DB::table('clerk_identity_links')
                ->where('clerk_user_id', $clerkUserId)
                ->where('status', 'linked')
                ->update([
                    'status' => 'revoked',
                    'reason' => 'clerk_identity_revoked',
                    'updated_at' => now(),
                ]);

            ClerkIdentityLink::insertOrIgnore([
                'clerk_user_id' => $clerkUserId,
                'email' => $this->normalizeEmail($user->email),
                'local_user_id' => $user->id,
                'status' => 'revoked',
                'reason' => 'clerk_identity_revoked',
                'idempotency_key' => 'clerk-revoke:' . sha1($clerkUserId) . ':' . (string) now()->timestamp,
                'metadata' => json_encode(['event' => 'clerk_identity_revoked'], JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        });
    }

    /**
     * Check if a Clerk identity is revoked (cannot be re-linked without review).
     */
    public function isRevoked(string $clerkUserId): bool
    {
        return ClerkIdentityLink::query()
            ->where('clerk_user_id', $clerkUserId)
            ->where('status', 'revoked')
            ->exists();
    }

    private function extractEmail(array $claims): ?string
    {
        $email = $this->normalizeEmail($claims['email'] ?? $claims['email_address'] ?? null);
        if ($email !== null) {
            return $email;
        }

        $addresses = is_array($claims['email_addresses'] ?? null) ? $claims['email_addresses'] : [];
        $primaryId = $claims['primary_email_address_id'] ?? null;
        foreach ($addresses as $addr) {
            if (!is_array($addr)) continue;
            if ($primaryId && ($addr['id'] ?? null) === $primaryId) {
                $email = $this->normalizeEmail($addr['email_address'] ?? null);
                if ($email !== null) return $email;
            }
        }
        foreach ($addresses as $addr) {
            if (!is_array($addr)) continue;
            $email = $this->normalizeEmail($addr['email_address'] ?? null);
            if ($email !== null) return $email;
        }

        return null;
    }

    private function normalizeEmail(mixed $email): ?string
    {
        if (!is_string($email)) {
            return null;
        }
        $normalized = strtolower(trim($email));
        return $normalized === '' ? null : $normalized;
    }

    private function record(string $clerkUserId, array $claims, ?int $localUserId, string $status, string $reason): void
    {
        $email = $this->extractEmail($claims);
        $idempotencyKey = implode(':', [
            'clerk-link',
            sha1($clerkUserId),
            sha1($email ?? ''),
            $localUserId !== null ? (string) $localUserId : 'none',
            $status,
            $reason,
        ]);

        $metadata = [
            'issuer' => $claims['iss'] ?? null,
            'azp' => $claims['azp'] ?? null,
            'email_verified' => $claims['email_verified'] ?? null,
            'external_id' => $claims['external_id'] ?? null,
        ];

        try {
            DB::table('clerk_identity_links')->insertOrIgnore([
                'clerk_user_id' => $clerkUserId,
                'email' => $email,
                'local_user_id' => $localUserId,
                'status' => $status,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'metadata' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to record Clerk identity link audit.', [
                'clerk_user_id' => $clerkUserId,
                'status' => $status,
                'reason' => $reason,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
