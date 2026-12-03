<?php

namespace App\Exceptions;

use RuntimeException;

/** Same tenant-scoped idempotency token was already committed; do not reserve/store twice. */
class DuplicateStorageReservationException extends RuntimeException {}
