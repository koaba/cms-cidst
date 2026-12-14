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

it('ne propose plus de changer de page d\'accueil', function () {
    ahsAccueil();
    Page::factory()->create(['title' => 'Page candidate']);

    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertDontSee('name="page_id"', false)
        ->assertDontSee('Page candidate')
        ->assertDontSee('Choisir cette page')
        ->assertDontSee("Revenir à l'ancien accueil", false);
});

it('propose d\'utiliser la page Accueil existante au lieu d\'en creer une seconde', function () {
    Page::factory()->create(['title' => 'Accueil', 'slug' => 'accueil']);

    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee('Utiliser la page Accueil')
        ->assertDontSee("Créer l'accueil", false);
});

it('reprend la page Accueil existante sans doublon', function () {
    $page = Page::factory()->create(['title' => 'Accueil', 'slug' => 'accueil']);

    $this->actingAs(adminUser())->post(route('admin.home.store'))->assertRedirect(route('admin.home.show'));

    expect(Page::count())->toBe(1)
        ->and(SiteSetting::current()->home_page_id)->toBe($page->id);
});

it('explique au Super Admin comment revenir a l\'ancien accueil', function () {
    ahsAccueil(['is_published' => true, 'published_at' => now()->subDay()]);

    $this->actingAs(adminUser())
        ->get(route('admin.home.show'))
        ->assertOk()
        ->assertSee("Pour réafficher l'ancien accueil", false);
});

it('refuse de supprimer la page d\'accueil', function () {
    $page = ahsAccueil();

    $this->actingAs(adminUser())
        ->delete(route('admin.pages.destroy', $page))
        ->assertRedirect(route('admin.home.show'))
        ->assertSessionHas('error');

    expect($page->fresh())->not->toBeNull()
        ->and(SiteSetting::current()->home_page_id)->toBe($page->id);
});

it('refuse aussi au role Publication de supprimer la page d\'accueil, meme avec le code', function () {
    $page = ahsAccueil();
    setDeleteCode('4242');

    $this->actingAs(publicationUser())
        ->delete(route('admin.pages.destroy', $page), ['delete_code' => '4242'])
        ->assertSessionHas('error');

    expect($page->fresh())->not->toBeNull();
});

it('supprime toujours une page ordinaire', function () {
    ahsAccueil();
    $autre = Page::factory()->create();

    $this->actingAs(adminUser())
        ->delete(route('admin.pages.destroy', $autre))
        ->assertRedirect(route('admin.pages.index'));

    expect($autre->fresh())->toBeNull();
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

function ahsChamps(string $html): array
{
    preg_match('/<textarea name="content"[^>]*>/', $html, $contenu);
    preg_match('/<input type="datetime-local" name="published_at"[^>]*>/', $html, $date);

    return [$contenu[0] ?? '', $date[0] ?? ''];
}

it('publie la page d\'accueil sans contenu ni date de publication', function () {
    $accueil = ahsAccueil(['content' => '', 'is_published' => false, 'published_at' => null]);

    $this->actingAs(adminUser())
        ->put(route('admin.pages.update', $accueil), ['title' => 'Accueil', 'content' => '', 'published_at' => '', 'is_published' => '1'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.home.show'));

    expect($accueil->fresh()->content)->toBe('')
        ->and($accueil->fresh()->isPubliclyVisible())->toBeTrue();
});

it('exige toujours le contenu et la date pour une autre page', function () {
    ahsAccueil();
    $autre = Page::factory()->create();

    $this->actingAs(adminUser())
        ->put(route('admin.pages.update', $autre), ['title' => 'Autre', 'content' => '', 'published_at' => ''])
        ->assertSessionHasErrors(['content', 'published_at']);
});

it('ne rend les champs contenu et date obligatoires que hors accueil', function () {
    $accueil = ahsAccueil();
    $autre = Page::factory()->create();
    $admin = adminUser();

    foreach (ahsChamps($this->actingAs($admin)->get(route('admin.pages.edit', $accueil))->getContent()) as $champ) {
        expect($champ)->not->toBe('')->not->toContain('required');
    }

    foreach (ahsChamps($this->actingAs($admin)->get(route('admin.pages.edit', $autre))->getContent()) as $champ) {
        expect($champ)->toContain('required');
    }
});
