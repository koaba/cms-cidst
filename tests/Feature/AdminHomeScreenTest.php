<?php

use App\Models\Page;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function ahsAccueil(array $attributs = []): Page
{
    $page = Page::factory()->create(['title' => 'Accueil', 'slug' => 'accueil'] + $attributs);
    SiteSetting::current()->update(['home_page_id' => $page->id]);

    return $page;
}

it('declare Accueil dans le menu admin pour tous les roles', function () {
    $item = collect(config('admin_menu'))->firstWhere('route', 'admin.home.show');

    expect($item)->not->toBeNull()
        ->and($item)->not->toHaveKey('roles')
        ->and($item['label'])->toBe('Accueil');
});

it('affiche le menu Accueil a chaque role', function () {
    foreach ([adminUser(), publicationUser()] as $user) {
        $this->actingAs($user)->get('/admin')->assertOk()->assertSee(route('admin.home.show'), false);
    }
});

it('propose au Super Admin de creer l accueil quand aucune page n est choisie', function () {
    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee("Créer l'accueil", false)
        ->assertSee('action="'.route('admin.home.store').'"', false);
});

it('ne propose pas la creation de l accueil au role Publication', function () {
    $this->actingAs(publicationUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertDontSee("Créer l'accueil", false)
        ->assertDontSee('action="'.route('admin.home.store').'"', false);
});

it('cree l accueil en brouillon, le choisit et revient sur l ecran', function () {
    $this->actingAs(adminUser())
        ->post(route('admin.home.store'))
        ->assertRedirect(route('admin.home.show'));

    $page = Page::findOrFail(SiteSetting::current()->home_page_id);

    expect($page->is_published)->toBeFalse()
        ->and($page->title)->toBe('Accueil')
        ->and($page->blocks()->where('type', 'banniere_hero')->exists())->toBeTrue()
        ->and($page->blocks()->where('type', 'sliders')->exists())->toBeTrue();
});

it('ne cree pas une seconde page quand l accueil existe deja', function () {
    $page = ahsAccueil();

    $this->actingAs(adminUser())->post(route('admin.home.store'))->assertRedirect(route('admin.home.show'));

    expect(Page::count())->toBe(1)
        ->and(SiteSetting::current()->home_page_id)->toBe($page->id);
});

it('refuse la creation de l accueil au role Publication', function () {
    $this->actingAs(publicationUser())->post(route('admin.home.store'))->assertForbidden();

    expect(Page::count())->toBe(0);
});

it('montre les quatre zones et le lien du Builder au Super Admin', function () {
    $page = ahsAccueil();

    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee('En-tête')
        ->assertSee('Corps de la page')
        ->assertSee('Barre latérale')
        ->assertSee('Pied de page')
        ->assertSee(route('admin.pages.builder.show', $page), false)
        ->assertSee(route('admin.pages.edit', $page), false)
        ->assertSee(route('admin.settings.edit'), false)
        ->assertSee(route('admin.menus.index'), false)
        ->assertSee(route('admin.news-tickers.index'), false);
});

it('ne montre a Publication que les liens qui lui sont ouverts', function () {
    $page = ahsAccueil();

    $this->actingAs(publicationUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee(route('admin.pages.builder.show', $page), false)
        ->assertSee(route('admin.news-tickers.index'), false)
        ->assertDontSee(route('admin.pages.edit', $page), false)
        ->assertDontSee(route('admin.settings.edit'), false)
        ->assertDontSee(route('admin.menus.index'), false);
});

it('signale que l accueil est en brouillon', function () {
    ahsAccueil(['is_published' => false]);

    $this->actingAs(adminUser())->get(route('admin.home.show'))->assertOk()->assertSee('Brouillon');
});

it('indique que l accueil est publie', function () {
    ahsAccueil(['is_published' => true, 'published_at' => now()->subDay()]);

    $this->actingAs(adminUser())->get(route('admin.home.show'))->assertOk()->assertSee('Publiée');
});
