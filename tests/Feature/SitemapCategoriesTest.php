<?php

use App\Models\Article;
use App\Models\Category;
use App\Models\PdfCategory;
use App\Models\PdfDocument;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => Cache::forget('sitemap.xml'));

it('liste une categorie de blog qui a un article visible', function () {
    $category = Category::factory()->create();
    Article::factory()->create(['is_published' => true, 'published_at' => now()->subDay()])
        ->categories()->attach($category);

    $this->get(route('sitemap'))->assertOk()
        ->assertSee('<loc>'.route('blog.category', $category).'</loc>', false);
});

it('omet une categorie de blog sans article visible', function () {
    $category = Category::factory()->create();
    Article::factory()->create(['is_published' => false])->categories()->attach($category);

    $this->get(route('sitemap'))->assertOk()
        ->assertDontSee('<loc>'.route('blog.category', $category).'</loc>', false);
});

it('liste une categorie de documents non vide', function () {
    $category = PdfCategory::factory()->create();
    PdfDocument::factory()->create(['pdf_category_id' => $category->id]);

    $this->get(route('sitemap'))->assertOk()
        ->assertSee('<loc>'.route('documents.category', $category).'</loc>', false);
});

it('omet une categorie de documents vide', function () {
    $category = PdfCategory::factory()->create();

    $this->get(route('sitemap'))->assertOk()
        ->assertDontSee('<loc>'.route('documents.category', $category).'</loc>', false);
});

it('vide le cache du sitemap quand une categorie est supprimee', function () {
    $category = Category::factory()->create();
    Article::factory()->create(['is_published' => true, 'published_at' => now()->subDay()])
        ->categories()->attach($category);
    $url = route('blog.category', $category);

    $this->get(route('sitemap'))->assertSee('<loc>'.$url.'</loc>', false);

    $category->delete();

    $this->get(route('sitemap'))->assertDontSee('<loc>'.$url.'</loc>', false);
});

it('omet une categorie de blog dont le seul article est sans date', function () {
    $category = Category::factory()->create();
    Article::factory()->create(['is_published' => true, 'published_at' => null])
        ->categories()->attach($category);

    $this->get(route('sitemap'))->assertOk()
        ->assertDontSee('<loc>'.route('blog.category', $category).'</loc>', false);
});
