<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Liveness/readiness probe used by uptime monitors and the deploy gate.
 * A response of 503 means the API is up but cannot serve traffic.
 */
class HealthController
{
    public function index(): JsonResponse
    {
        $database = ucfirst(DB::connection()->getDriverName()) . ' connected';
        $status = 'healthy';
        $httpStatus = 200;

        try {
            DB::select('select 1');
        } catch (\Throwable $e) {
            report($e);
            Log::error('Health check database failure', ['exception' => get_class($e)]);
            $database = 'unavailable';
            $status = 'degraded';
            $httpStatus = 503;
        }

        return response()->json([
            'status' => $status,
            'application' => 'TaisarTownHub Laravel API',
            'database' => $database,
            // Explicit integration states. A disabled or unverified integration
            // is reported as such — never implied "healthy" by omission.
            // Only static driver names / booleans are exposed: no credentials,
            // env values, file paths or stack traces.
            'integrations' => [
                'mail' => [
                    'driver' => (string) config('mail.default'),
                    'status' => config('mail.default') === 'smtp' ? 'enabled' : 'non_production_transport',
                ],
                'queue' => [
                    'driver' => (string) config('queue.default'),
                    'status' => 'configured',
                ],
                'cache' => [
                    'driver' => (string) config('cache.default'),
                    'status' => 'configured',
                ],
                'malware_scanning' => [
                    'status' => config('malware.enabled') ? 'enabled' : 'disabled',
                    'driver' => (string) config('malware.scanner', 'clamav'),
                    'fail_closed' => (bool) config('malware.fail_closed'),
                ],
                'vault_encryption' => [
                    'status' => config('vault.encryption.enabled') ? 'enabled' : 'disabled',
                ],
            ],
            'timestamp' => now()->toIso8601String(),
        ], $httpStatus);
    }
}
