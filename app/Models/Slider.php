<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class Slider extends Model
{
    use HasFactory;

    protected $fillable = ['title', 'subtitle', 'image', 'link_url', 'order', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** @return MorphToMany<Media, $this> */
    public function media(): MorphToMany
    {
        return $this->morphToMany(Media::class, 'mediable')
            ->withPivot('order')
            ->orderByPivot('order');
    }

    /** Image du slider, lue dans la mediatheque ; null si aucune. */
    public function cover(): ?Media
    {
        return $this->media->first(fn (Media $media) => str_starts_with((string) $media->mime_type, 'image/'));
    }
}
