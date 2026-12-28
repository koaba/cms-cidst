<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\SavesSeoMeta;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkDeleteArticlesRequest;
use App\Http\Requests\Admin\StoreArticleRequest;
use App\Http\Requests\Admin\UpdateArticleRequest;
use App\Models\Article;
use App\Models\Category;
use App\Services\ArticleDeleter;
use App\Services\MediaSyncService;
use Illuminate\Support\Facades\DB;

class ArticleController extends Controller
{
    use SavesSeoMeta;

    public function __construct(private MediaSyncService $mediaSync) {}

    public function index()
    {
        $articles = Article::with('user')->withCount('pageViews')->latest('published_at')->paginate(10);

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

            $path = $this->mediaSync->syncCoverImage($request, null);
            // La couverture vit dans cover_media_id : la colonne image n'est plus ecrite.
            unset($validated['image']);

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
                // L'ancienne valeur ne doit pas survivre au remplacement.
                $validated['image'] = null;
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

    public function destroy(Article $article, ArticleDeleter $deleter)
    {
        $deleter->delete($article);

        return redirect()->route('admin.articles.index')->with('success', 'Article supprimé avec succès.');
    }

    public function bulkDestroy(BulkDeleteArticlesRequest $request, ArticleDeleter $deleter)
    {
        $articles = Article::query()->whereIn('id', $request->validated('ids'))->orderBy('id')->get();
        $deleter->deleteMany($articles);

        $count = $articles->count();

        return redirect()->route('admin.articles.index')
            ->with('success', $count === 1 ? '1 article supprimé.' : "{$count} articles supprimés.");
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
