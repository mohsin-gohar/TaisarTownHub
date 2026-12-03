<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Atomic storage reservation for an in-progress upload.
 *
 * Reservations close the race between two concurrent uploads. `token` is a
 * unique idempotency key; active reservations count against remaining quota;
 * committed/released/expired reservations do not. `committed` rows are retained
 * as audit, `released` rows mark failed uploads, `expired` rows are cleaned.
 */
class AgencyStorageReservation extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMMITTED = 'committed';
    public const STATUS_RELEASED = 'released';
    public const STATUS_EXPIRED = 'expired';

    protected $table = 'agency_storage_reservations';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'agency_id', 'token', 'bytes', 'category', 'status',
        'source', 'expires_at', 'released_at', 'committed_at', 'meta',
    ];

    protected $casts = [
        'bytes' => 'integer',
        'expires_at' => 'datetime',
        'released_at' => 'datetime',
        'committed_at' => 'datetime',
        'meta' => 'array',
    ];

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class, 'agency_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
