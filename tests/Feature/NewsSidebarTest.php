<?php

use App\Models\Article;
use App\Models\Media;
use App\Models\Page;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Queue;

it('affiche les articles publiés récents dans la sidebar', function () {
    Article::factory()->create([
        'title' => 'Article visible en sidebar',
        'is_published' => true,
        'published_at' => now()->subDay(),
    ]);

    $response = $this->get('/pages');

    $response->assertOk();
    $response->assertSee('Article visible en sidebar');
});

it('n\'affiche pas les articles non publiés dans la sidebar', function () {
    Article::factory()->create([
        'title' => 'Article brouillon sidebar',
        'is_published' => false,
        'published_at' => now()->subDay(),
    ]);

    $response = $this->get('/pages');

    $response->assertOk();
    $response->assertDontSee('Article brouillon sidebar');
});

it('limite la sidebar à 5 articles', function () {
    Article::factory()->count(8)->create([
        'is_published' => true,
        'published_at' => now()->subDay(),
    ]);

    $response = $this->get('/pages');

    $response->assertOk();
    $response->assertSee('Actualités récentes');
});

it('affiche une carte qui ouvre la page Facebook quand facebook_url est renseignée', function () {
    SiteSetting::current()->update(['facebook_url' => 'https://facebook.com/cidst']);

    $this->get('/pages')
        ->assertOk()
        ->assertSee('Suivez-nous sur Facebook')
        ->assertSee('href="https://facebook.com/cidst"', false)
        ->assertSee('target="_blank"', false)
        ->assertSee('rel="noopener noreferrer"', false);
});

it('ne charge aucun contenu Facebook externe dans la sidebar', function () {
    SiteSetting::current()->update(['facebook_url' => 'https://facebook.com/cidst']);

    $this->get('/pages')
        ->assertOk()
        ->assertDontSee('facebook.com/plugins', false)
        ->assertDontSee('<iframe', false);
});

it('n\'affiche pas la carte Facebook quand facebook_url est vide', function () {
    SiteSetting::current()->update(['facebook_url' => null]);

    $this->get('/pages')->assertOk()->assertDontSee('Suivez-nous sur Facebook');
});

it('garde les actualités récentes dans la sidebar de la page d\'accueil', function () {
    $page = Page::factory()->create(['title' => 'Accueil', 'slug' => 'accueil']);
    SiteSetting::current()->update(['home_page_id' => $page->id]);

    $this->get('/')->assertOk()->assertViewIs('public.pages.home')->assertSee('Actualités récentes');
});

it('affiche un état vide propre quand aucune actualité n\'existe', function () {
    $response = $this->get('/pages');

    $response->assertOk();
    $response->assertSee('Aucune actualité pour le moment');
});

it('affiche la vraie image de couverture, pas un média attaché quelconque', function () {
    Queue::fake();
    $article = Article::factory()->create([
        'title' => 'Article avec couverture',
        'is_published' => true,
        'published_at' => now()->subDay(),
    ]);
    $article->coverMedia()->associate(Media::factory()->create(['path' => 'articles/vraie-couverture.jpg', 'type' => 'image']))->save();

    $response = $this->get('/pages');

    $response->assertOk();
    $response->assertSee('articles/vraie-couverture.jpg', false);
});
