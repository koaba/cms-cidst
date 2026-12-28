<?php

namespace App\Models;

use App\Concerns\HasPageViews;
use App\Concerns\HasPublicVisibility;
use App\Concerns\HasSeo;
use App\Contracts\HasPublicUrl;
use App\Traits\HasOrderedMediaCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Article extends Model implements HasPublicUrl
{
    use HasFactory;
    use HasOrderedMediaCollection;
    use HasPageViews;
    use HasPublicVisibility;
    use HasSeo;

    protected $fillable = ['title', 'slug', 'content', 'image', 'user_id', 'is_published', 'published_at', 'gallery_display'];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    public function getRouteKeyName()
    {
        return 'slug';
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class);
    }

    public function media()
    {
        return $this->morphToMany(Media::class, 'mediable')
            ->withPivot('order')
            ->orderByPivot('order');
    }

    /** Image a la une (hors galerie media()), voir colonne cover_media_id. */
    public function coverMedia()
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }

    /**
     * Adresse de l'image a la une : le media lie, sinon l'ancienne colonne image
     * (repli a retirer avec la colonne).
     */
    public function coverUrl(): ?string
    {
        /** @var Media|null $cover */
        $cover = $this->getRelationValue('coverMedia');
        $path = $cover->path ?? $this->image;

        return $path ? Storage::url($path) : null;
    }

    public function diaporamas()
    {
        return $this->morphMany(Diaporama::class, 'diaporamable')->orderBy('order');
    }

    public function videos()
    {
        return $this->morphMany(Video::class, 'videoable')->orderBy('order');
    }

    public function videoMedia()
    {
        return $this->media()->where('media.type', 'video');
    }

    public function publicUrl(): string
    {
        return route('blog.show', $this);
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($article) {
            $baseSlug = Str::slug($article->title);
            $slug = $baseSlug;
            $counter = 1;

            while (static::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$counter;
                $counter++;
            }

            $article->slug = $slug;
        });
    }

    /** Articles montres dans les listes du blog : publies et dates (un article sans date n'y figure pas). */
    public function scopeListed($query): void
    {
        $query->where('is_published', true)->where('published_at', '<=', now());
    }
}
