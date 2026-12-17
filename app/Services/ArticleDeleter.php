<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Media;
use App\Traits\HasOrphanMediaCleanup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Supprime des articles avec leurs medias, diaporamas, videos et couverture.
 * Tout est dans une seule transaction ; les fichiers ne sont effaces qu'apres sa validation
 * (les evenements `deleting` de Media et Video utilisent DB::afterCommit), donc une erreur ne retire rien.
 */
class ArticleDeleter
{
    use HasOrphanMediaCleanup;

    public function __construct(private readonly MediaOverviewService $mediaOverview) {}

    public function delete(Article $article): void
    {
        $this->deleteMany(collect([$article]));
    }

    /** @param  Collection<int, Article>  $articles */
    public function deleteMany(Collection $articles): void
    {
        DB::transaction(fn () => $articles->each($this->deleteOne(...)));
    }

    private function deleteOne(Article $article): void
    {
        $article->load('diaporamas');

        // Galerie simple
        $this->detachAndPruneOrphanMedia($article);

        // Diaporamas : nettoie les medias de chaque diaporama, puis le diaporama lui-meme
        foreach ($article->diaporamas as $diaporama) {
            $this->detachAndPruneOrphanMedia($diaporama);
            $diaporama->delete();
        }

        foreach ($article->videos as $video) {
            $video->delete();
        }

        $image = $article->image;
        $cover = $article->coverMedia;

        $article->delete();

        if ($cover && ! $this->mediaOverview->isInUse($cover)) {
            $cover->delete();
        }

        if ($image && ! Media::query()->where('path', $image)->exists()) {
            DB::afterCommit(fn () => Storage::disk('public')->delete($image));
        }
    }
}
