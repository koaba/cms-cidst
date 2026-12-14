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

function ahsPayloadPage(): array
{
    return ['title' => 'Titre', 'content' => 'Contenu', 'published_at' => '2026-10-22T14:30', 'is_published' => '1'];
}

it('propose au Super Admin de choisir une autre page comme accueil, sans lister la page actuelle', function () {
    ahsAccueil();
    $autre = Page::factory()->create(['title' => 'Page candidate']);

    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee(route('admin.home-page.update'), false)
        ->assertSee('value="'.$autre->id.'"', false)
        ->assertSee('Page candidate')
        ->assertSee('Choisir cette page');
});

it('propose le choix d\'une page meme quand aucun accueil n\'est choisi', function () {
    $autre = Page::factory()->create(['title' => 'Page candidate']);

    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee('value="'.$autre->id.'"', false);
});

it('ne montre pas le choix de page au role Publication', function () {
    ahsAccueil();
    Page::factory()->create(['title' => 'Page candidate']);

    $this->actingAs(publicationUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertDontSee(route('admin.home-page.update'), false)
        ->assertDontSee('Choisir cette page');
});

it('permet de revenir a l\'ancien accueil depuis l\'ecran Accueil', function () {
    ahsAccueil();

    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee("Revenir à l'ancien accueil", false);
});

it('affiche l\'erreur d\'un choix invalide sur l\'ecran Accueil', function () {
    $this->actingAs(adminUser())
        ->from(route('admin.home.show'))
        ->put(route('admin.home-page.update'), ['page_id' => 999])
        ->assertRedirect(route('admin.home.show'))
        ->assertSessionHasErrors('page_id');
});

it('detaille la barre laterale : actualites recentes automatiques et Facebook non renseigne', function () {
    ahsAccueil();
    SiteSetting::current()->update(['facebook_url' => null]);

    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee('Actualités récentes')
        ->assertSee('Facebook : lien non renseigné', false)
        ->assertSee('YouTube et LinkedIn');
});

it('detaille la barre laterale : carte Facebook affichee quand le lien est renseigne', function () {
    ahsAccueil();
    SiteSetting::current()->update(['facebook_url' => 'https://facebook.com/cidst']);

    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee('Facebook : carte affichée', false);
});

it('ramene le lien de retour du Builder de l\'accueil vers l\'ecran Accueil', function () {
    $accueil = ahsAccueil();
    $autre = Page::factory()->create();

    $this->actingAs(adminUser())
        ->get(route('admin.pages.builder.show', $accueil))
        ->assertOk()
        ->assertSee('href="'.route('admin.home.show').'"', false)
        ->assertSee("Retour à l'accueil", false);

    $this->actingAs(adminUser())
        ->get(route('admin.pages.builder.show', $autre))
        ->assertOk()
        ->assertSee('Retour à la page');
});

it('revient sur l\'ecran Accueil apres la modification de la page d\'accueil', function () {
    $accueil = ahsAccueil();

    $this->actingAs(adminUser())
        ->put(route('admin.pages.update', $accueil), ahsPayloadPage())
        ->assertRedirect(route('admin.home.show'));
});

it('revient sur la liste des pages apres la modification d\'une autre page', function () {
    ahsAccueil();
    $autre = Page::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.pages.update', $autre), ahsPayloadPage())
        ->assertRedirect(route('admin.pages.index'));
});
