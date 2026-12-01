<?php

namespace App\Support;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use stdClass;
use Throwable;

class ClerkJwtVerifier
{
    /**
     * Verify a Clerk JWT and return the subject + claims.
     *
     * @return array{sub:string,claims:array<string,mixed>}
     *
     * @throws RuntimeException when verification fails or Clerk is misconfigured.
     */
    public function verify(string $token): array
    {
        if (!config('clerk.enabled')) {
            throw new RuntimeException('Clerk authentication is disabled.');
        }
        if (app()->environment('production') && !config('clerk.allow_production', false)) {
            throw new RuntimeException('Clerk authentication is not allowed in production.');
        }

        $issuer = trim((string) config('clerk.issuer', ''));
        $jwksUrl = trim((string) config('clerk.jwks_url', ''));
        if ($jwksUrl === '' && $issuer !== '') {
            $jwksUrl = rtrim($issuer, '/') . '/.well-known/jwks.json';
        }

        if ($issuer === '' || $jwksUrl === '') {
            throw new RuntimeException('Clerk issuer/JWKS configuration is missing.');
        }

        $keys = $this->keys($jwksUrl);
        if ($keys === []) {
            throw new RuntimeException('Clerk JWKS contains no usable keys.');
        }

        $previousLeeway = JWT::$leeway;
        JWT::$leeway = max(0, (int) config('clerk.clock_skew_seconds', 60));

        try {
            $decoded = JWT::decode($token, $keys);
        } catch (Throwable $e) {
            $message = $e->getMessage();
            // Unknown kid recovery: invalidate cache and retry once.
            if (str_contains(strtolower($message), 'key') || str_contains(strtolower($message), 'kid')) {
                $cacheKey = 'clerk:jwks:' . sha1($jwksUrl);
                Cache::forget($cacheKey);
                $freshKeys = $this->keys($jwksUrl);
                if ($freshKeys !== [] && $freshKeys !== $keys) {
                    try {
                        $decoded = JWT::decode($token, $freshKeys);
                    } catch (Throwable $e2) {
                        Log::warning('Clerk JWT verification failed after JWKS refresh.', ['error' => $e2->getMessage()]);
                        throw new RuntimeException('Invalid Clerk token.');
                    }
                } else {
                    Log::warning('Clerk JWT verification failed.', ['error' => $message]);
                    throw new RuntimeException('Invalid Clerk token.');
                }
            } else {
                Log::warning('Clerk JWT verification failed.', ['error' => $message]);
                throw new RuntimeException('Invalid Clerk token.');
            }
        } finally {
            JWT::$leeway = $previousLeeway;
        }

        $claims = $this->claims($decoded);
        $sub = trim((string) ($claims['sub'] ?? ''));
        if ($sub === '') {
            throw new RuntimeException('Clerk token missing subject claim.');
        }

        $tokenIssuer = trim((string) ($claims['iss'] ?? ''));
        if ($tokenIssuer === '' || rtrim($tokenIssuer, '/') !== rtrim($issuer, '/')) {
            throw new RuntimeException('Clerk token issuer mismatch.');
        }

        $authorizedParties = config('clerk.authorized_parties', []);
        // In production, require a non-empty azp allowlist.
        if (app()->environment('production')) {
            if (!is_array($authorizedParties) || $authorizedParties === []) {
                throw new RuntimeException('Clerk authorized parties must be configured in production.');
            }
            $azp = trim((string) ($claims['azp'] ?? ''));
            if ($azp === '' || !in_array($azp, $authorizedParties, true)) {
                throw new RuntimeException('Clerk token authorized party mismatch.');
            }
        } elseif (is_array($authorizedParties) && $authorizedParties !== []) {
            $azp = trim((string) ($claims['azp'] ?? ''));
            if ($azp === '' || !in_array($azp, $authorizedParties, true)) {
                throw new RuntimeException('Clerk token authorized party mismatch.');
            }
        }

        // Validate not-before claim.
        $nbf = $claims['nbf'] ?? null;
        if (is_numeric($nbf)) {
            $now = time();
            $leeway = max(0, (int) config('clerk.clock_skew_seconds', 60));
            if ($now + $leeway < (int) $nbf) {
                throw new RuntimeException('Clerk token not yet valid.');
            }
        }

        // Validate audience if configured.
        $audience = config('clerk.audience', null);
        if (is_string($audience) && $audience !== '') {
            $tokenAud = $claims['aud'] ?? null;
            $auds = is_array($tokenAud) ? $tokenAud : [$tokenAud];
            if (!in_array($audience, $auds, true)) {
                throw new RuntimeException('Clerk token audience mismatch.');
            }
        }

        return ['sub' => $sub, 'claims' => $claims];
    }

    /**
     * @return array<string, Key>
     */
    private function keys(string $jwksUrl): array
    {
        $cacheTtl = max(60, (int) config('clerk.jwks_cache_ttl', 3600));
        $cacheKey = 'clerk:jwks:' . sha1($jwksUrl);

        $jwks = Cache::remember($cacheKey, $cacheTtl, function () use ($jwksUrl): array {
            $response = Http::acceptJson()->timeout(10)->get($jwksUrl);
            if (!$response->ok()) {
                throw new RuntimeException('Unable to fetch Clerk JWKS.');
            }

            $data = $response->json();
            return is_array($data) ? $data : [];
        });

        if (!is_array($jwks) || !isset($jwks['keys']) || !is_array($jwks['keys'])) {
            Cache::forget($cacheKey);
            throw new RuntimeException('Invalid Clerk JWKS response.');
        }

        try {
            $keys = JWK::parseKeySet($jwks);
        } catch (Throwable $e) {
            Cache::forget($cacheKey);
            Log::warning('Clerk JWKS parse failed.', ['error' => $e->getMessage()]);
            throw new RuntimeException('Unable to parse Clerk JWKS.');
        }

        return is_array($keys) ? $keys : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function claims(stdClass $decoded): array
    {
        $claims = json_decode(json_encode($decoded, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        return is_array($claims) ? $claims : [];
    }
}
