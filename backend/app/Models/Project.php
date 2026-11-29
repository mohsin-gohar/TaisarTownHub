<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    // Keep this list aligned with the actual `projects` table. The legacy
    // `location`/`isFeatured` entries were removed because no such columns
    // exist in the schema; ProjectController only performs generic reads.
    protected $fillable = [
        'id', 'title', 'subtitle', 'description', 'phase', 'sector',
        'startingPricePKR', 'formattedPrice', 'status', 'images', 'features'
    ];

    protected $casts = [
        'images' => 'array',
        'features' => 'array',
        'startingPricePKR' => 'integer',
    ];
}