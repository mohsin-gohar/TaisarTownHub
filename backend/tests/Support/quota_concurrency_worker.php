<?php

declare(strict_types=1);

use App\Services\AgencyStorageQuotaService;

$args = array_slice($argv, 1);
$agencyId = (string) ($args[0] ?? '');
$bytes = (int) ($args[1] ?? 0);
$token = (string) ($args[2] ?? '');
$source = (string) ($args[3] ?? 'concurrency_worker');

require __DIR__ . '/../../vendor/autoload.php';

$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$output = ['accepted' => false, 'code' => null];

try {
    $reservation = app(AgencyStorageQuotaService::class)->reserve(
        $agencyId,
        $bytes,
        AgencyStorageQuotaService::CATEGORY_DOCUMENT,
        $token,
        $source,
        300,
        ['worker_pid' => getmypid(), 'bytes' => $bytes],
    );

    $output = [
        'accepted' => true,
        'id' => $reservation->id,
        'agency_id' => $reservation->agency_id,
        'bytes' => $reservation->bytes,
        'token' => $reservation->token,
        'status' => $reservation->status,
    ];
} catch (App\Exceptions\StorageQuotaExceededException $e) {
    $output = [
        'accepted' => false,
        'code' => 'storage_quota_exceeded',
        'limit_bytes' => $e->agencyStorageLimit,
        'used_bytes' => $e->agencyStorageUsed,
        'reserved_bytes' => $e->agencyStorageReserved,
        'requested_bytes' => $e->requestedBytes,
        'remaining_bytes' => $e->remainingBytes(),
    ];
} catch (Throwable $e) {
    $output = ['accepted' => false, 'code' => 'error', 'error_class' => get_class($e)];
}

echo json_encode($output, JSON_THROW_ON_ERROR);
