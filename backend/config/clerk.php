<?php

return [

    /*
    |--------------------------------------------------------------------------
    * Clerk Authentication (Stage 1 foundation — additive to Sanctum)
    *--------------------------------------------------------------------------
    *
    * Clerk is disabled by default. Sanctum remains the primary authentication
    * method. Enable Clerk only after identity resolution, MFA, RBAC, tenant
    * context, and webhook handling are fully tested.
    */

    'enabled' => (bool) filter_var(env('CLERK_AUTH_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    * Production guard
    *--------------------------------------------------------------------------
    *
    * Never enable Clerk in production unless explicitly approved. This prevents
    * accidental production enablement via environment variables.
    */
    'allow_production' => (bool) filter_var(env('CLERK_ALLOW_PRODUCTION', 'false'), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    * Clerk API credentials
    *--------------------------------------------------------------------------
    */
    'secret_key' => env('CLERK_SECRET_KEY'),
    'publishable_key' => env('CLERK_PUBLISHABLE_KEY'),

    /*
    |--------------------------------------------------------------------------
    * JWT audience (optional)
    *--------------------------------------------------------------------------
    */
    'audience' => env('CLERK_JWT_AUDIENCE'),

    /*
    |--------------------------------------------------------------------------
    * JWT verification
    *--------------------------------------------------------------------------
    *
    * The issuer is your Clerk Frontend API URL (e.g. https://clerk.yourdomain.com).
    * JWKS URL defaults to <issayer>/.well-known/jwks.json if not set.
    */
    'issuer' => env('CLERK_JWT_ISSUER'),
    'jwks_url' => env('CLERK_JWKS_URL'),

    /*
    |--------------------------------------------------------------------------
    * Authorized parties (azp)
    *--------------------------------------------------------------------------
    *
    * Comma-separated list of authorized parties. When non-empty, tokens whose
    * `azp` claim is not in this list are rejected.
    */
    'authorized_parties' => array_filter(array_map('trim', explode(',', env('CLERK_AUTHORIZED_PARTIES', '')))),

    /*
    |--------------------------------------------------------------------------
    * Webhook signing secret
    *--------------------------------------------------------------------------
    *
    * The Clerk webhook signing secret (starts with whsec_). Used to verify
    * incoming webhook signatures.
    */
    'webhook_signing_secret' => env('CLERK_WEBHOOK_SIGNING_SECRET'),

    /*
    |--------------------------------------------------------------------------
    * Webhook tolerance (seconds)
    *--------------------------------------------------------------------------
    */
    'webhook_tolerance_seconds' => (int) env('CLERK_WEBHOOK_TOLERANCE_SECONDS', 300),

    /*
    |--------------------------------------------------------------------------
    * JWKS cache TTL (seconds)
    *--------------------------------------------------------------------------
    */
    'jwks_cache_ttl' => (int) env('CLERK_JWKS_CACHE_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    * Clock skew tolerance (seconds)
    *--------------------------------------------------------------------------
    */
    'clock_skew_seconds' => (int) env('CLERK_CLOCK_SKEW_SECONDS', 60),

];
