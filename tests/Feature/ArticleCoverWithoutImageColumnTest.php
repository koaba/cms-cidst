<?php

use App\Models\Article;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Cache::flush();
});

function articleSansColonneImage(): Article
{
    $article = Article::factory()->create(['published_at' => now()->subDay(), 'image' => null]);
    $media = Media::factory()->create(['path' => 'articles/seule-couverture.jpg', 'type' => 'image']);
    $article->coverMedia()->associate($media)->save();

    return $article;
}

it('garde l image et sa visionneuse sur la page d un article sans colonne image', function () {
    $article = articleSansColonneImage();

    $this->get(route('blog.show', $article))->assertOk()->assertSee('id="diaporama-data-featured"', false);
});

it('affiche la couverture sans colonne image hors de la page de l article', function (string $route) {
    articleSansColonneImage();

    $this->get(route($route))->assertOk()->assertSee('articles/seule-couverture.jpg');
})->with([
    'liste du blog' => 'blog.index',
    'barre laterale' => 'pages.index',
]);
