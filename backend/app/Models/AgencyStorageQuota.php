<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Per-agency storage quota. Default (no row) is 2GB free. */
class AgencyStorageQuota extends Model
{
    protected $table = 'agency_storage_quotas';

    protected $primaryKey = 'agency_id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'agency_id', 'limit_bytes', 'is_unlimited', 'updated_by',
    ];

    protected $casts = [
        'limit_bytes' => 'integer',
        'is_unlimited' => 'boolean',
    ];

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class, 'agency_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
