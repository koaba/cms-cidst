<?php

// Un champ facultatif laisse vide dans un formulaire de l'admin ne doit jamais provoquer d'erreur 500
// (valeur null ecrite dans une colonne NOT NULL). Un test par champ, via dataset.
// Couvre : articles, pages, menus, bandeau (messages), sliders (edition).
// Les Reglages ont leur propre fichier : SettingsEmptyFieldsTest.

use App\Models\Article;
use App\Models\Menu;
use App\Models\NewsTicker;
use App\Models\Page;
use App\Models\Slider;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Queue::fake();
    Storage::fake('public');
});

function effArticle(array $extra = []): array
{
    return ['title' => 'Titre', 'content' => 'Contenu'] + $extra;
}

function effPage(array $extra = []): array
{
    return ['title' => 'Titre', 'content' => 'Contenu', 'published_at' => '2026-10-22T14:30'] + $extra;
}

dataset('effArticleVides', [
    'case Publier' => [['is_published' => '']],
    'affichage de la galerie' => [['gallery_display' => '']],
    'date de publication' => [['published_at' => '']],
    'categories' => [['categories' => '']],
    'seo titre' => [['seo' => ['meta_title' => '']]],
    'seo description' => [['seo' => ['meta_description' => '']]],
    'seo adresse canonique' => [['seo' => ['canonical_url' => '']]],
    'seo case Ne pas indexer' => [['seo' => ['no_index' => '']]],
]);

dataset('effPageVides', [
    'adresse (slug)' => [['slug' => '']],
    'case Publier' => [['is_published' => '']],
    'seo titre' => [['seo' => ['meta_title' => '']]],
    'seo case Ne pas indexer' => [['seo' => ['no_index' => '']]],
]);

// ---------------------------------------------------------------- Articles

it('cree un article quand le champ facultatif est vide : :dataset', function (array $vide) {
    $this->actingAs(adminUser())
        ->post(route('admin.articles.store'), effArticle($vide))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.articles.index'));

    expect(Article::count())->toBe(1);
})->with('effArticleVides');

it('modifie un article quand le champ facultatif est vide : :dataset', function (array $vide) {
    $article = Article::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.articles.update', $article), effArticle($vide))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.articles.index'));

    expect($article->fresh()->title)->toBe('Titre');
})->with('effArticleVides');

it('depublie un article quand la case Publier est envoyee vide', function () {
    $article = Article::factory()->create(['is_published' => true]);

    $this->actingAs(adminUser())
        ->put(route('admin.articles.update', $article), effArticle(['is_published' => '']))
        ->assertRedirect(route('admin.articles.index'));

    expect((bool) $article->fresh()->is_published)->toBeFalse();
});

it('depublie un article quand la case Publier est envoyee a 0', function () {
    $article = Article::factory()->create(['is_published' => true]);

    $this->actingAs(adminUser())
        ->put(route('admin.articles.update', $article), effArticle(['is_published' => '0']))
        ->assertRedirect(route('admin.articles.index'));

    expect((bool) $article->fresh()->is_published)->toBeFalse();
});

it('garde l affichage de la galerie quand le champ est envoye vide', function () {
    $article = Article::factory()->create(['gallery_display' => 'slideshow']);

    $this->actingAs(adminUser())
        ->put(route('admin.articles.update', $article), effArticle(['gallery_display' => '']))
        ->assertRedirect(route('admin.articles.index'));

    expect($article->fresh()->gallery_display)->toBe('slideshow');
});

it('enregistre Ne pas indexer a faux pour un article quand la case est envoyee vide', function () {
    $article = Article::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.articles.update', $article), effArticle(['seo' => ['no_index' => '']]))
        ->assertRedirect(route('admin.articles.index'));

    expect($article->seo()->first()->no_index)->toBeFalse();
});

it('envoie 0 avant la case Publier pour que decocher la case depublie : :dataset', function (string $ecran) {
    $article = Article::factory()->create();
    $url = $ecran === 'creation' ? route('admin.articles.create') : route('admin.articles.edit', $article);

    $html = $this->actingAs(adminUser())->get($url)->assertOk()->getContent();

    expect($html)->toContain('<input type="hidden" name="is_published" value="0">');
})->with(['creation' => ['creation'], 'edition' => ['edition']]);

// ---------------------------------------------------------------- Pages

it('cree une page quand le champ facultatif est vide : :dataset', function (array $vide) {
    $this->actingAs(adminUser())
        ->post(route('admin.pages.store'), effPage($vide))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.pages.index'));

    expect(Page::count())->toBe(1);
})->with('effPageVides');

it('modifie une page quand le champ facultatif est vide : :dataset', function (array $vide) {
    $page = Page::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.pages.update', $page), effPage($vide))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.pages.index'));

    expect($page->fresh()->title)->toBe('Titre');
})->with('effPageVides');

it('enregistre Ne pas indexer a faux pour une page quand la case est envoyee vide', function () {
    $page = Page::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.pages.update', $page), effPage(['seo' => ['no_index' => '']]))
        ->assertRedirect(route('admin.pages.index'));

    expect($page->seo()->first()->no_index)->toBeFalse();
});

// ---------------------------------------------------------------- Menus

dataset('effMenuVides', [
    'emplacement' => [['location' => '']],
    'ordre' => [['order' => '']],
    'case Actif' => [['is_active' => '']],
    'menu parent' => [['parent_id' => '']],
]);

it('cree un menu quand le champ facultatif est vide : :dataset', function (array $vide) {
    $this->actingAs(adminUser())
        ->post(route('admin.menus.store'), ['label' => 'Accueil', 'target' => '/'] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.menus.index'));

    expect(Menu::count())->toBe(1);
})->with('effMenuVides');

it('modifie un menu quand le champ facultatif est vide : :dataset', function (array $vide) {
    $menu = Menu::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.menus.update', $menu), ['label' => 'Nouveau', 'target' => '/'] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.menus.index'));

    expect($menu->fresh()->label)->toBe('Nouveau');
})->with('effMenuVides');

// ---------------------------------------------------------------- Bandeau (messages)

dataset('effTickerVides', [
    'lien' => [['link_url' => '']],
    'ordre' => [['order' => '']],
]);

it('cree un message du bandeau quand le champ facultatif est vide : :dataset', function (array $vide) {
    $this->actingAs(adminUser())
        ->post(route('admin.news-tickers.store'), ['content' => 'Message'] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.news-tickers.index'));

    expect(NewsTicker::count())->toBe(1);
})->with('effTickerVides');

it('modifie un message du bandeau quand le champ facultatif est vide : :dataset', function (array $vide) {
    $ticker = NewsTicker::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.news-tickers.update', $ticker), ['content' => 'Nouveau message'] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.news-tickers.index'));

    expect($ticker->fresh()->content)->toBe('Nouveau message');
})->with('effTickerVides');

// ---------------------------------------------------------------- Sliders (edition)

dataset('effSliderVides', [
    'sous-titre' => [['subtitle' => '']],
    'lien' => [['link_url' => '']],
    'ordre' => [['order' => '']],
]);

it('modifie un slider quand le champ facultatif est vide : :dataset', function (array $vide) {
    $slider = Slider::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.sliders.update', $slider), ['title' => 'Nouveau titre'] + $vide)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.sliders.index'));

    expect($slider->fresh()->title)->toBe('Nouveau titre');
})->with('effSliderVides');
