<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side default-off guard for online payment gateways.
 *
 * Applied to checkout, verification, invoice-creation and webhook routes.
 * When `payments.enabled` is false (the default) the request is rejected
 * with 503 before any Stripe/Flutterwave call, subscription change or audit
 * write can happen. Hiding checkout UI is not a substitute for this guard.
 */
class EnsurePaymentsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('payments.enabled', false)) {
            return response()->json([
                'success' => false,
                'message' => 'Online payments are disabled. No payment was created.',
                'code' => 'payments_disabled',
            ], 503);
        }

        return $next($request);
    }
}
