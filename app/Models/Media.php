<?php

namespace App\Models;

use App\Enums\PdfProcessingStatus;
use App\Jobs\ProcessMediaImage;
use App\Support\VideoEmbed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    use HasFactory;

    protected $table = 'media';

    protected $fillable = ['path', 'thumbnail_path', 'original_name', 'mime_type', 'size', 'type', 'source_type', 'url', 'apply_watermark', 'width', 'height', 'variants', 'pdf_status', 'pdf_watermark', 'pdf_status_at'];

    protected $casts = [
        'apply_watermark' => 'boolean',
        'width' => 'integer',
        'height' => 'integer',
        'variants' => 'array',
        'pdf_status' => PdfProcessingStatus::class,
        'pdf_watermark' => 'boolean',
        'pdf_status_at' => 'datetime',
    ];

    public function mediables()
    {
        return $this->hasMany(Mediable::class);
    }

    /** Usages calcules par preloadUsages() ; null tant qu'aucun prechargement n'a eu lieu. */
    protected ?array $preloadedUsages = null;

    public function usages(): array
    {
        if ($this->preloadedUsages === null) {
            self::preloadUsages([$this]);
        }

        return $this->preloadedUsages;
    }

    /** @param  Builder<Media>  $query */
    public function scopePdfPending(Builder $query): void
    {
        $query->where('pdf_status', PdfProcessingStatus::Pending->value);
    }

    /**
     * Traitement bloque : "en cours" depuis plus longtemps que le delai de Ghostscript + 5 minutes
     * (processus tue, serveur redemarre). Meme principe que Backup::stale().
     *
     * @param  Builder<Media>  $query
     */
    public function scopePdfStale(Builder $query): void
    {
        $query->where('pdf_status', PdfProcessingStatus::Running->value)
            ->where('pdf_status_at', '<', now()->subSeconds((int) config('services.pdf_compression.timeout', 300) + 300));
    }

    /** Media sans aucun usage : ni pivot, ni couverture, ni articles.image, ni image Open Graph. */
    public function scopeUnused(Builder $query): void
    {
        $query->doesntHave('mediables')
            ->whereNotIn('id', Article::query()->whereNotNull('cover_media_id')->select('cover_media_id'))
            ->where(fn (Builder $q) => $q->whereNull('path')->orWhere(fn (Builder $q) => $q
                ->whereNotIn('path', Article::query()->whereNotNull('image')->select('image'))
                ->whereNotIn('path', SeoMeta::query()->whereNotNull('og_image')->select('og_image'))));
    }

    /**
     * Calcule les usages de toute une collection avec un nombre de requetes
     * independant du nombre de medias. usages() renvoie ensuite le resultat.
     *
     * @param  iterable<Media>  $media
     */
    public static function preloadUsages(iterable $media): void
    {
        $media = EloquentCollection::make($media)->loadMissing('mediables');
        $pivots = $media->flatMap->mediables;

        $models = [];
        foreach ($pivots->groupBy('mediable_type') as $type => $group) {
            if (! class_exists($type) || ! is_subclass_of($type, Model::class)) {
                continue;
            }

            $instance = new $type;
            $models[$type] = $type::query()
                ->whereIn($instance->getKeyName(), $group->pluck('mediable_id')->unique()->all())
                ->get()
                ->keyBy(fn (Model $model) => $model->getKey());
        }

        // Usages sans pivot : couverture et ancienne colonne image des articles, image Open Graph.
        $paths = $media->pluck('path')->filter()->all();
        $articles = Article::query()->whereIn('cover_media_id', $media->modelKeys())->orWhereIn('image', $paths)->get();
        $metas = SeoMeta::query()->with('seoable')->whereIn('og_image', $paths)->get();

        foreach ($media as $item) {
            $direct = $articles->filter(fn (Article $article) => (int) $article->cover_media_id === $item->id
                || ($item->path && $article->image === $item->path));
            $shared = $item->path
                ? $metas->where('og_image', $item->path)->map(fn (SeoMeta $meta) => $meta->seoable)
                : [];

            $item->preloadedUsages = collect($item->mediables)
                ->map(fn ($pivot) => $models[$pivot->mediable_type][$pivot->mediable_id] ?? null)
                ->concat($direct)
                ->concat($shared)
                ->filter()
                ->unique(fn (Model $model) => $model::class.':'.$model->getKey())
                ->map(fn (Model $model) => self::usageOf($model))
                ->values()
                ->all();
        }
    }

    private static function usageOf(Model $model): array
    {
        return [
            'type' => class_basename($model),
            'title' => $model->title ?? $model->name ?? $model->label ?? '(sans titre)',
        ];
    }

    public function getThumbnailUrlAttribute(): string
    {
        if ($this->type === 'video' && $this->source_type === 'external') {
            return $this->youtube_thumbnail ?? '';
        }

        return Storage::disk('public')->url($this->thumbnail_path ?? $this->path);
    }

    /** Image a montrer dans une grille ; null quand le media n'a rien d'affichable (PDF ou video sans miniature). */
    public function getPreviewUrlAttribute(): ?string
    {
        if ($this->type === 'video' && $this->source_type === 'external') {
            return $this->youtube_thumbnail;
        }

        $path = $this->thumbnail_path
            ?? (str_starts_with((string) $this->mime_type, 'image/') ? $this->path : null);

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function getEmbedUrlAttribute(): ?string
    {
        if ($this->type !== 'video' || $this->source_type !== 'external') {
            return null;
        }

        return VideoEmbed::embedUrl($this->url);
    }

    public function getYoutubeThumbnailAttribute(): ?string
    {
        $id = VideoEmbed::youtubeId($this->url);

        return $id ? "https://img.youtube.com/vi/{$id}/hqdefault.jpg" : null;
    }

    public function getTitleAttribute(): ?string
    {
        return $this->original_name;
    }

    public function getMimeAttribute(): ?string
    {
        return $this->mime_type;
    }

    public function getDisplayUrlAttribute(): ?string
    {
        if ($this->path) {
            return Storage::disk('public')->url($this->path);
        }

        return $this->url;
    }

    public function getSrcsetAttribute(): string
    {
        $disk = Storage::disk('public');

        $candidates = collect($this->variants ?? [])
            ->sortKeys()
            ->map(fn ($path, $width) => $disk->url($path).' '.$width.'w');

        if ($candidates->isNotEmpty() && $this->width) {
            $candidates->push($this->display_url.' '.$this->width.'w');
        }

        return $candidates->implode(', ');
    }

    protected static function boot()
    {
        parent::boot();

        static::created(function (Media $media) {
            if ($media->type === 'image' && $media->mime_type && str_starts_with($media->mime_type, 'image/')) {
                ProcessMediaImage::dispatch($media);
            }
        });

        static::deleting(function ($media) {
            if ($media->path) {
                Storage::disk('public')->delete($media->path);
            }
            if ($media->thumbnail_path) {
                Storage::disk('public')->delete($media->thumbnail_path);
            }
            foreach ($media->variants ?? [] as $variantPath) {
                Storage::disk('public')->delete($variantPath);
            }
        });
    }
}
