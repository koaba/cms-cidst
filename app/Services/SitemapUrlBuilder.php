<?php

namespace App\Services;

use App\Models\Article;
use App\Models\Category;
use App\Models\Page;
use App\Models\PdfCategory;
use App\Models\PdfDocument;
use App\Support\HomePage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Construit la liste des URL du sitemap : accueil, pages de liste non vides,
 * puis chaque article, page (hors page d'accueil) et document PDF indexable.
 */
class SitemapUrlBuilder
{
    /**
     * @return Collection<int, array{loc: string, lastmod: ?string}>
     */
    public function build(): Collection
    {
        $articles = Article::publiclyVisible()->with('seo')->get();
        // La page d'accueil choisie est servie sur "/", deja listee en tete.
        $pages = Page::publiclyVisible()->with('seo')->get()->reject(fn (Page $page) => HomePage::is($page));
        $documents = PdfDocument::all();
        $blogCategories = Category::query()->whereHas('articles', function (Builder $query): void {
            /** @var Builder<Article> $query */
            $query->publiclyVisible();
        })->get();
        $documentCategories = PdfCategory::query()->has('documents')->get();

        return collect([['loc' => url('/'), 'lastmod' => null]])
            ->concat($this->listing(route('blog.index'), $articles))
            ->concat($this->listing(route('pages.index'), $pages))
            ->concat($this->listing(route('documents.index'), $documents))
            ->concat($this->categories('blog.category', $blogCategories))
            ->concat($this->categories('documents.category', $documentCategories))
            ->concat($this->entries($this->indexable($articles)))
            ->concat($this->entries($this->indexable($pages)))
            ->concat($this->entries($documents))
            ->values();
    }

    /**
     * Une page de liste n'existe dans le sitemap que si elle a du contenu ;
     * sa date est celle de la derniere modification, noindex compris.
     */
    private function listing(string $url, Collection $items): Collection
    {
        $latest = $items->max('updated_at');

        return collect($latest ? [['loc' => $url, 'lastmod' => $latest->toAtomString()]] : []);
    }

    /** Pages de categorie non vides ; le protocole n'exige pas de lastmod. */
    private function categories(string $route, Collection $categories): Collection
    {
        return $categories->toBase()->map(fn (Model $category) => ['loc' => route($route, $category), 'lastmod' => null]);
    }

    private function indexable(Collection $items): Collection
    {
        return $items->reject(fn (Model $item) => $item->seo?->no_index);
    }

    private function entries(Collection $items): Collection
    {
        return $items->toBase()->map(fn (Model $item) => [
            'loc' => $item->publicUrl(),
            'lastmod' => $item->updated_at->toAtomString(),
        ]);
    }
}
