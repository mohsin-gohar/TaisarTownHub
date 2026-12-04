<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // The API prefix is applied by routes/api.php from
        // config('app.api_prefix'). It cannot be resolved with env() here:
        // bootstrap/app.php runs BEFORE .env is loaded, so an env() call would
        // only see real OS env vars and ignore a .env-only APP_API_PREFIX.
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->throttleApi();
        // Sanctum first-party stateful requests get Laravel's CSRF middleware in
        // addition to the token/Bearer path; SANCTUM_STATEFUL_DOMAINS + CORS still
        // apply. This never disables CSRF and does not affect pure Bearer API use.
        $middleware->statefulApi();
        // G-16: outermost middleware so the correlation ID wraps (and is
        // echoed on) every response, including error renderers.
        $middleware->prepend([\App\Http\Middleware\CorrelationId::class]);
        // Resolve the real client IP from X-Forwarded-For only for configured
        // trusted proxies (prevents IP spoofing for rate limiting & audit logs).
        $middleware->append([\App\Http\Middleware\TrustProxies::class]);
        // Baseline security headers on every response (global stack).
        $middleware->append([\App\Http\Middleware\SecurityHeaders::class]);
        // Resolve the acting agency from the authenticated user's OWN
        // memberships (never from request bodies) for every API request.
        // Priority ensures auth middleware runs before AgencyContext.
        $middleware->alias(['payments.enabled' => \App\Http\Middleware\EnsurePaymentsEnabled::class]);
        $middleware->priority([
            \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \App\Http\Middleware\AgencyContext::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);
        $middleware->api(append: [\App\Http\Middleware\AgencyContext::class]);
        // Token-only API: never redirect unauthenticated guests to a named
        // 'login' web route (Laravel's default calls route('login') inside the
        // Authenticate middleware, which crashes with RouteNotFoundException
        // before the 401 JSON renderer can run).
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Unauthenticated API requests must get JSON 401 — never a redirect to
        // a named 'login' route (which does not exist in this token-only API).
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Authentication required.',
                ], 401);
            }
        });

        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed.',
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*')) {
                // Preserve Laravel's expected HTTP semantics for common
                // framework exceptions instead of flattening them into 500s.
                $status = match (true) {
                    $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException => 404,
                    $e instanceof \Illuminate\Auth\Access\AuthorizationException => 403,
                    $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface => $e->getStatusCode(),
                    default => 500,
                };

                // Keep API responses stable and avoid disclosing model names,
                // SQL details, file paths or internal exception messages.
                $message = match ($status) {
                    403 => 'Permission denied.',
                    404 => 'Resource not found.',
                    422 => 'Validation failed.',
                    429 => 'Too many requests.',
                    default => $status < 500 ? 'Request could not be completed.' : 'Server error.',
                };
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], $status);
            }
        });
    })->create();