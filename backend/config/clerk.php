<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Clerk Authentication (additive, feature-flagged)
    |--------------------------------------------------------------------------
    |
    | Stage 1 foundation only. When disabled, the application continues to use
    | Sanctum authentication exactly as before. Do not enable in production until
    | Clerk JWT verification, user linking, MFA compatibility, and RBAC/tenant
    | isolation tests pass.
    |
    */

    'enabled' => (bool) env('CLERK_AUTH_ENABLED', false),

    // Stage 3 safety: dual-auth must not be enabled in production.
    'allow_production' => (bool) env('CLERK_ALLOW_PRODUCTION', false),

    // Clerk secret key (backend only). Never expose to frontend or commit.
    'secret_key' => env('CLERK_SECRET_KEY'),

    // Publishable key is safe for frontend; kept here for server-side reference.
    'publishable_key' => env('CLERK_PUBLISHABLE_KEY'),

    // JWT issuer, e.g. https://<your-clerk-domain>
    'issuer' => env('CLERK_JWT_ISSUER'),

    // JWKS URL. If empty, derived from issuer as <issuer>/.well-known/jwks.json.
    'jwks_url' => env('CLERK_JWKS_URL'),

    // Optional comma-separated authorized parties (azp claim).
    'authorized_parties' => array_values(array_filter(array_map(
        static fn (string $value): string => trim($value),
        explode(',', (string) env('CLERK_AUTHORIZED_PARTIES', ''))
    ))),

    // Clerk webhook signing secret (Stage 3). Stored now for config completeness.
    'webhook_signing_secret' => env('CLERK_WEBHOOK_SIGNING_SECRET'),
    'webhook_tolerance_seconds' => (int) env('CLERK_WEBHOOK_TOLERANCE_SECONDS', 300),

    // JWKS cache TTL in seconds.
    'jwks_cache_ttl' => (int) env('CLERK_JWKS_CACHE_TTL', 3600),

    // Small clock skew allowance for exp/nbf validation.
    'clock_skew_seconds' => (int) env('CLERK_CLOCK_SKEW_SECONDS', 60),
];
