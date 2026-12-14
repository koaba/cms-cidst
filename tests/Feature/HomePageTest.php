<?php

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\SiteSetting;
use App\Support\HomePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

function homePageCree(array $attributs = [], string $texte = 'Bienvenue sur la page accueil'): Page
{
    $page = Page::factory()->create(['title' => 'Accueil CIDST', 'slug' => 'accueil'] + $attributs);
    PageBlock::create(['page_id' => $page->id, 'type' => 'texte', 'data' => ['title' => '', 'content' => $texte], 'order' => 0]);

    return $page;
}

function homePageChoisie(?Page $page): void
{
    SiteSetting::current()->update(['home_page_id' => $page?->id]);
}

it("garde l'accueil par defaut tant qu'aucune page d'accueil n'est choisie", function () {
    homePageCree();

    $this->get('/')->assertOk()->assertViewIs('welcome');
});

it("affiche les blocs de la page d'accueil choisie et publiee", function () {
    homePageChoisie(homePageCree());

    $this->get('/')
        ->assertOk()
        ->assertViewIs('public.pages.home')
        ->assertSee('Bienvenue sur la page accueil')
        ->assertDontSee('Retour aux pages');
});

it("revient a l'accueil par defaut si la page choisie est un brouillon", function () {
    homePageChoisie(homePageCree(['is_published' => false]));

    $this->get('/')->assertOk()->assertViewIs('welcome');
});

it("revient a l'accueil par defaut apres la suppression de la page choisie", function () {
    $page = homePageCree();
    homePageChoisie($page);
    $this->get('/')->assertViewIs('public.pages.home');

    $page->delete();

    expect(SiteSetting::current()->home_page_id)->toBeNull();
    $this->get('/')->assertOk()->assertViewIs('welcome');
});

it("redirige en 301 l'adresse /pages/<slug> de la page d'accueil vers /", function () {
    homePageChoisie(homePageCree());

    $this->get('/pages/accueil')->assertStatus(301)->assertRedirect(route('home'));
});

it("ne redirige pas une page qui n'est pas l'accueil", function () {
    homePageChoisie(homePageCree());
    $autre = Page::factory()->create(['title' => 'Autre', 'slug' => 'autre']);

    $this->get('/pages/autre')->assertOk();
    expect($autre->publicUrl())->toBe(route('pages.show', $autre));
});

it("donne / comme adresse publique et canonique a la page d'accueil", function () {
    $page = homePageCree();
    homePageChoisie($page);

    expect(HomePage::is($page))->toBeTrue()
        ->and($page->publicUrl())->toBe(route('home'));

    $this->get('/')->assertSee('<link rel="canonical" href="'.route('home').'">', false);
});

it("ajoute un titre h1 invisible quand la page d'accueil n'a pas de banniere", function () {
    homePageChoisie(homePageCree());

    $this->get('/')->assertSee('<h1 class="sr-only">Accueil CIDST</h1>', false);
});

it("ne liste pas l'adresse /pages/<slug> de la page d'accueil dans le sitemap", function () {
    homePageChoisie(homePageCree());
    Cache::forget('sitemap.xml');

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertDontSee('/pages/accueil')
        ->assertSee('<loc>'.url('/').'</loc>', false);
});

it("permet au Super Admin de choisir puis de retirer la page d'accueil", function () {
    $page = homePageCree();
    $admin = adminUser();

    $this->actingAs($admin)
        ->put(route('admin.home-page.update'), ['page_id' => $page->id])
        ->assertRedirect(route('admin.home.show'));
    expect(SiteSetting::current()->home_page_id)->toBe($page->id);

    $this->actingAs($admin)
        ->put(route('admin.home-page.update'), ['page_id' => ''])
        ->assertRedirect(route('admin.home.show'));
    expect(SiteSetting::current()->home_page_id)->toBeNull();
});

it("vide le cache du sitemap quand la page d'accueil change", function () {
    $page = homePageCree();
    Cache::forever('sitemap.xml', collect());

    $this->actingAs(adminUser())->put(route('admin.home-page.update'), ['page_id' => $page->id]);

    expect(Cache::has('sitemap.xml'))->toBeFalse();
});

it("refuse une page d'accueil inexistante", function () {
    $this->actingAs(adminUser())
        ->put(route('admin.home-page.update'), ['page_id' => 999])
        ->assertSessionHasErrors('page_id');

    expect(SiteSetting::current()->home_page_id)->toBeNull();
});

it("refuse au role Publication de choisir la page d'accueil", function () {
    $page = homePageCree();

    $this->actingAs(publicationUser())
        ->put(route('admin.home-page.update'), ['page_id' => $page->id])
        ->assertForbidden();
});

it("ne liste pas la page d'accueil dans Administration > Pages", function () {
    $page = homePageCree();
    Page::factory()->create(['title' => 'Autre page']);
    homePageChoisie($page);

    $this->actingAs(adminUser())
        ->get(route('admin.pages.index'))
        ->assertOk()
        ->assertSee('Autre page')
        ->assertDontSee('Accueil CIDST')
        ->assertDontSee('data-home-page', false);
});

it("ne propose plus de choisir l'accueil depuis la liste des pages", function () {
    Page::factory()->create(['title' => 'Autre page']);

    $this->actingAs(adminUser())
        ->get(route('admin.pages.index'))
        ->assertOk()
        ->assertSee('Autre page')
        ->assertDontSee('D&eacute;finir comme accueil', false)
        ->assertDontSee("Retirer de l'accueil", false);
});
