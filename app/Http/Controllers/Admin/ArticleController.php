<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\SavesSeoMeta;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreArticleRequest;
use App\Http\Requests\Admin\UpdateArticleRequest;
use App\Models\Article;
use App\Models\Category;
use App\Models\Media;
use App\Services\MediaOverviewService;
use App\Services\MediaSyncService;
use App\Traits\HasOrphanMediaCleanup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ArticleController extends Controller
{
    use HasOrphanMediaCleanup, SavesSeoMeta;

    public function __construct(private MediaSyncService $mediaSync) {}

    public function index()
    {
        $articles = Article::latest('published_at')->paginate(10);

        return view('admin.articles.index', compact('articles'));
    }

    public function create()
    {
        $categories = Category::all();

        return view('admin.articles.create', compact('categories'));
    }

    public function store(StoreArticleRequest $request)
    {
        $validated = $this->withoutNullColumns($request->validated());

        $article = DB::transaction(function () use ($request, $validated) {
            $validated['user_id'] = auth()->id();
            $validated['published_at'] = $validated['published_at'] ?? now();

            if ($path = $this->mediaSync->syncCoverImage($request, null)) {
                $validated['image'] = $path;
            }

            $article = Article::create($validated);
            if ($path) {
                $this->mediaSync->syncCoverMedia($request, $article, $path);
            }
            $this->saveSeo($article, $validated);
            $article->categories()->sync($validated['categories'] ?? []);

            $this->mediaSync->syncGallery($request, $article);
            $this->mediaSync->syncPdfs($request, $article);
            $this->mediaSync->syncDiaporamas($request, $article);
            $this->mediaSync->syncVideos($request, $article);

            return $article;
        });

        return redirect()->route('admin.articles.index')->with('success', 'Article créé avec succès.');
    }

    public function show(Article $article)
    {
        //
    }

    public function edit(Article $article)
    {
        $article->load(['diaporamas.media', 'videoMedia', 'media']);
        $categories = Category::all();

        return view('admin.articles.edit', compact('article', 'categories'));
    }

    public function update(UpdateArticleRequest $request, Article $article)
    {
        $validated = $this->withoutNullColumns($request->validated());

        DB::transaction(function () use ($request, $validated, $article) {
            $validated['published_at'] = $validated['published_at'] ?? $article->published_at ?? now();

            if ($path = $this->mediaSync->syncCoverImage($request, $article)) {
                $validated['image'] = $path;
            }

            $article->update($validated);
            if ($path) {
                $this->mediaSync->syncCoverMedia($request, $article, $path);
            }
            $this->saveSeo($article, $validated);
            $article->categories()->sync($validated['categories'] ?? []);

            $this->mediaSync->syncGallery($request, $article, isUpdate: true);
            $this->mediaSync->syncPdfs($request, $article, isUpdate: true);
            $this->mediaSync->syncDiaporamas($request, $article, isUpdate: true);
            $this->mediaSync->syncVideos($request, $article, isUpdate: true);
        });

        return redirect()->route('admin.articles.index')->with('success', 'Article modifié avec succès.');
    }

    public function destroy(Article $article)
    {
        $article->load(['diaporamas']);

        DB::transaction(function () use ($article) {
            // Galerie simple
            $this->detachAndPruneOrphanMedia($article);

            // Diaporamas : nettoie les médias de chaque diaporama, puis le diaporama lui-même
            foreach ($article->diaporamas as $diaporama) {
                $this->detachAndPruneOrphanMedia($diaporama);
                $diaporama->delete();
            }

            // Vidéos : le model event `deleting` sur Video supprime le fichier si uploadé
            foreach ($article->videos as $video) {
                $video->delete();
            }

            $image = $article->image;
            $cover = $article->coverMedia;

            $article->delete();

            if ($cover && ! app(MediaOverviewService::class)->isInUse($cover)) {
                $cover->delete();
            }

            if ($image && ! Media::query()->where('path', $image)->exists()) {
                Storage::disk('public')->delete($image);
            }
        });

        return redirect()->route('admin.articles.index')->with('success', 'Article supprimé avec succès.');
    }

    /**
     * Les colonnes is_published et gallery_display n'acceptent pas null : une case envoyee vide
     * vaut "non cochee", un choix envoye vide est ignore (valeur actuelle ou defaut conserves).
     */
    private function withoutNullColumns(array $validated): array
    {
        if (array_key_exists('is_published', $validated)) {
            $validated['is_published'] = (bool) $validated['is_published'];
        }

        if (($validated['gallery_display'] ?? null) === null) {
            unset($validated['gallery_display']);
        }

        return $validated;
    }
}
