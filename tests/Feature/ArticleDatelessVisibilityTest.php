<?php

use App\Models\Article;
use App\Models\Page;
use Database\Seeders\ArticleSeeder;

function datelessArticle(): Article
{
    return Article::factory()->create(['title' => 'Article sans date', 'published_at' => null]);
}

it('repond 404 sur un article publie sans date', function () {
    $this->get(route('blog.show', datelessArticle()))->assertNotFound();
});

it('exclut un article sans date de la recherche', function () {
    $article = datelessArticle();

    $this->get('/recherche?q=sans+date')->assertOk()->assertDontSee(route('blog.show', $article));
});

it('exclut un article sans date du sitemap', function () {
    $article = datelessArticle();

    $this->get('/sitemap.xml')->assertOk()->assertDontSee(route('blog.show', $article));
});

it('garde visible une page publiee sans date', function () {
    $page = Page::factory()->create(['is_published' => true, 'published_at' => null]);

    expect($page->isPubliclyVisible())->toBeTrue()
        ->and(Page::publiclyVisible()->whereKey($page->id)->exists())->toBeTrue();
});

it('date les anciens articles publies sans toucher aux brouillons', function () {
    $published = datelessArticle();
    $draft = Article::factory()->create(['is_published' => false, 'published_at' => null]);

    (require database_path('migrations/2026_12_28_200000_backfill_published_at_on_articles_table.php'))->up();

    expect($published->fresh()->published_at?->toDateTimeString())->toBe($published->created_at->toDateTimeString())
        ->and($draft->fresh()->published_at)->toBeNull()
        ->and($published->fresh()->isPubliclyVisible())->toBeTrue();
});

it('cree des articles de demonstration visibles', function () {
    adminUser();

    $this->seed(ArticleSeeder::class);

    expect(Article::publiclyVisible()->count())->toBe(15)
        ->and(Article::whereNull('published_at')->count())->toBe(0);
});
