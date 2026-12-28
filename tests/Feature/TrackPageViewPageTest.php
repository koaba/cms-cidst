<?php

use App\Models\Article;
use App\Models\Page;
use App\Models\PageView;

it('enregistre une vue sur une page publique', function () {
    $page = Page::factory()->create(['published_at' => now()->subDay()]);

    $this->get(route('pages.show', $page))->assertOk();

    expect(PageView::count())->toBe(1)
        ->and(PageView::first()->viewable_type)->toBe(Page::class)
        ->and(PageView::first()->viewable_id)->toBe($page->id);
});

it('ne compte pas une page non publiee', function () {
    $page = Page::factory()->create(['is_published' => false]);

    $this->get(route('pages.show', $page))->assertNotFound();

    expect(PageView::count())->toBe(0);
});

it('affiche le nombre de vues de chaque article dans la liste admin', function () {
    $article = Article::factory()->create();
    $article->pageViews()->createMany(array_fill(0, 3, [
        'ip_hash' => 'hash', 'user_agent' => 'test', 'viewed_at' => now(),
    ]));

    $response = $this->actingAs(adminUser())->get(route('admin.articles.index'))->assertOk();

    expect($response->viewData('articles')->first()->page_views_count)->toBe(3);
    $response->assertSee('<td class="p-3">3</td>', false);
});
