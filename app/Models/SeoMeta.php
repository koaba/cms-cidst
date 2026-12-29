<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SeoMeta extends Model
{
    protected $fillable = [
        'meta_title',
        'meta_description',
        'og_image',
        'og_media_id',
        'canonical_url',
        'no_index',
    ];

    protected function casts(): array
    {
        return ['no_index' => 'boolean'];
    }

    /** @return BelongsTo<Media, $this> */
    public function ogMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'og_media_id');
    }

    public function seoable(): MorphTo
    {
        return $this->morphTo();
    }
}
