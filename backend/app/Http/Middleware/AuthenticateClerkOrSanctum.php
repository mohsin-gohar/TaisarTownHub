<?php

namespace App\Http\Middleware;

use App\Support\ClerkIdentityResolver;
use App\Support\ClerkJwtVerifier;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateClerkOrSanctum
{
    public function __construct(
        private readonly ClerkJwtVerifier $verifier,
        private readonly ClerkIdentityResolver $resolver,
    ) {
    }

    /**
     * Authenticate using Clerk JWT (when enabled) or fall back to Sanctum.
     *
     * Clerk is additive: existing Sanctum routes remain unchanged. This
     * middleware must be explicitly applied to routes that should accept
     * Clerk authentication.
     *
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = (string) $request->bearerToken();

        $clerkEnabled = (bool) config('clerk.enabled')
            && !(app()->environment('production') && !config('clerk.allow_production', false));

        if ($clerkEnabled && $this->looksLikeJwt($bearer)) {
            try {
                $verified = $this->verifier->verify($bearer);
            } catch (\Throwable $e) {
                throw new AuthenticationException('Invalid Clerk token.');
            }

            $user = $this->resolver->resolve($verified['sub'], $verified['claims']);

            if (!$user) {
                throw new AuthenticationException('Clerk identity is not linked to a local account.');
            }

            if ($user->authenticationBlockedReason() !== null) {
                throw new AuthenticationException('Account is not allowed to authenticate.');
            }

            Auth::setUser($user);
            Auth::guard('sanctum')->setUser($user);
            $request->setUserResolver(static fn () => $user);
            $request->attributes->set('auth_provider', 'clerk');
            $request->attributes->set('clerk_claims', $verified['claims']);

            return $next($request);
        }

        // Sanctum fallback (existing behavior). Resolve strictly from the
        // request's bearer token/session; do not clear a user the guard already
        // holds (Sanctum::actingAs in tests, and Octane-scoped guards, rely on
        // it). Clerk never reaches this branch with a user set.
        Auth::shouldUse('sanctum');
        $user = Auth::guard('sanctum')->user();
        if (!$user) {
            throw new AuthenticationException('Unauthenticated.');
        }

        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);
        $request->attributes->set('auth_provider', 'sanctum');
        return $next($request);
    }

    private function looksLikeJwt(string $token): bool
    {
        $token = trim($token);
        if ($token === '' || substr_count($token, '.') !== 2) {
            return false;
        }

        // Sanctum tokens are typically "id|plaintext" or prefixed; Clerk JWTs are base64url segments.
        return str_starts_with($token, 'eyJ');
    }
}
