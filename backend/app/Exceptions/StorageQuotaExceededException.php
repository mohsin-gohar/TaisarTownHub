<?php

namespace App\Exceptions;

use RuntimeException;

/** Raised when an upload would exceed an agency's storage quota. */
class StorageQuotaExceededException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $agencyStorageLimit,
        public readonly int $agencyStorageUsed,
        public readonly int $agencyStorageReserved,
        public readonly int $requestedBytes,
    ) {
        parent::__construct($message);
    }

    public function remainingBytes(): int
    {
        return max(0, $this->agencyStorageLimit - $this->agencyStorageUsed - $this->agencyStorageReserved);
    }
}
