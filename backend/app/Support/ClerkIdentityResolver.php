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

        $linkedUser = User::query()->where('clerk_user_id', $clerkUserId)->first();
        if ($linkedUser) {
            $this->record($clerkUserId, $claims, $linkedUser->id, 'linked', 'already_linked');
            return $linkedUser;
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
