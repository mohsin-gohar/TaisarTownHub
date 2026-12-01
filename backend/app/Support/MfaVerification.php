<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * MFA verification state.
 *
 * Sanctum verification is bound to one personal access token id. Clerk
 * verification is bound to the cryptographically verified Clerk session id
 * (`sid`) AND the local Laravel user id. Neither proof is reusable across a
 * different token/session.
 */
final class MfaVerification
{
    public const TTL_SECONDS = 24 * 60 * 60;

    public static function key(int $userId, int $tokenId): string
    {
        return 'mfa_verified:' . $userId . ':' . $tokenId;
    }

    public static function clerkKey(int $userId, string $clerkSessionId): string
    {
        return 'mfa_verified_clerk:' . $userId . ':' . hash('sha256', $clerkSessionId);
    }

    private static function indexKey(int $userId): string
    {
        return 'mfa_verified_ids:' . $userId;
    }

    private static function clerkIndexKey(int $userId): string
    {
        return 'mfa_verified_clerk_sids:' . $userId;
    }

    public static function isVerified(int $userId, int $tokenId): bool
    {
        return Cache::has(self::key($userId, $tokenId));
    }

    public static function isClerkSessionVerified(int $userId, string $clerkSessionId): bool
    {
        $clerkSessionId = trim($clerkSessionId);
        if ($clerkSessionId === '') {
            return false;
        }

        return Cache::has(self::clerkKey($userId, $clerkSessionId));
    }

    public static function stamp(int $userId, int $tokenId): void
    {
        Cache::put(self::key($userId, $tokenId), now(), self::TTL_SECONDS);

        $ids = Cache::get(self::indexKey($userId), []);
        $ids = is_array($ids) ? $ids : [];
        if (!in_array($tokenId, $ids, true)) {
            $ids[] = $tokenId;
        }
        Cache::put(self::indexKey($userId), $ids, self::TTL_SECONDS);
    }

    public static function stampClerkSession(int $userId, string $clerkSessionId): void
    {
        $clerkSessionId = trim($clerkSessionId);
        if ($clerkSessionId === '') {
            return;
        }

        Cache::put(self::clerkKey($userId, $clerkSessionId), now(), self::TTL_SECONDS);

        $sids = Cache::get(self::clerkIndexKey($userId), []);
        $sids = is_array($sids) ? $sids : [];
        $hash = hash('sha256', $clerkSessionId);
        if (!in_array($hash, $sids, true)) {
            $sids[] = $hash;
        }
        Cache::put(self::clerkIndexKey($userId), $sids, self::TTL_SECONDS);
    }

    public static function forgetToken(int $userId, int $tokenId): void
    {
        Cache::forget(self::key($userId, $tokenId));
        $ids = Cache::get(self::indexKey($userId), []);
        if (is_array($ids)) {
            Cache::put(self::indexKey($userId), array_values(array_filter(
                $ids,
                fn ($id) => (int) $id !== $tokenId
            )), self::TTL_SECONDS);
        }
    }

    public static function forgetClerkSession(int $userId, string $clerkSessionId): void
    {
        $clerkSessionId = trim($clerkSessionId);
        if ($clerkSessionId === '') {
            return;
        }

        $hash = hash('sha256', $clerkSessionId);
        Cache::forget(self::clerkKey($userId, $clerkSessionId));
        $sids = Cache::get(self::clerkIndexKey($userId), []);
        if (is_array($sids)) {
            Cache::put(self::clerkIndexKey($userId), array_values(array_filter(
                $sids,
                fn ($id) => (string) $id !== $hash
            )), self::TTL_SECONDS);
        }
    }

    public static function forgetAll(int $userId): void
    {
        $ids = Cache::get(self::indexKey($userId), []);
        foreach ((array) $ids as $id) {
            Cache::forget(self::key($userId, (int) $id));
        }
        Cache::forget(self::indexKey($userId));

        $sids = Cache::get(self::clerkIndexKey($userId), []);
        foreach ((array) $sids as $hash) {
            Cache::forget('mfa_verified_clerk:' . $userId . ':' . $hash);
        }
        Cache::forget(self::clerkIndexKey($userId));
    }
}
