<?php

use App\Blocks\BlockRegistry;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\SiteSetting;
use App\Models\Slider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;

uses(RefreshDatabase::class);

function hcpReglages(array $valeurs = []): void
{
    SiteSetting::current()->update($valeurs + [
        'hero_title' => 'Savoir fiable sur le climat',
        'hero_subtitle' => 'Une documentation scientifique ouverte.',
        'cta_primary_label' => 'Lire les articles',
        'cta_primary_target' => 'pages.index',
        'cta_secondary_label' => 'Nous contacter',
        'cta_secondary_target' => '/contact',
    ]);
}

function hcpLance(array $options = []): void
{
    test()->artisan('home:create-page', $options)->assertExitCode(0);
}

function hcpPage(): Page
{
    return Page::where('title', 'Accueil')->firstOrFail();
}

function hcpTypes(Page $page): array
{
    return $page->blocks()->whereNull('parent_id')->orderBy('order')->pluck('type')->all();
}

it('cree une page Accueil en brouillon, sans la choisir comme accueil', function () {
    $admin = adminUser();
    hcpReglages();

    hcpLance();

    $page = hcpPage();
    expect($page->is_published)->toBeFalse()
        ->and($page->status)->toBe('draft')
        ->and($page->slug)->toBe('accueil')
        ->and($page->user_id)->toBe($admin->id)
        ->and(SiteSetting::current()->home_page_id)->toBeNull();
});

it('place banniere, boutons, colonnes mission puis sliders dans cet ordre', function () {
    adminUser();
    hcpReglages();

    hcpLance();

    expect(hcpTypes(hcpPage()))->toBe(['banniere_hero', 'bouton', 'bouton', 'colonnes', 'sliders']);
});

it('reprend le titre et le sous-titre des reglages dans la banniere', function () {
    adminUser();
    hcpReglages();

    hcpLance();

    $hero = hcpPage()->blocks()->where('type', 'banniere_hero')->firstOrFail();
    expect($hero->data['titre'])->toBe('Savoir fiable sur le climat')
        ->and($hero->data['sous_titre'])->toBe('Une documentation scientifique ouverte.');
});

it('reprend les deux boutons, un nom de route devenant un chemin du site', function () {
    adminUser();
    hcpReglages();

    hcpLance();

    $boutons = hcpPage()->blocks()->where('type', 'bouton')->orderBy('order')->get();
    expect($boutons[0]->data)->toMatchArray(['label' => 'Lire les articles', 'url' => '/pages', 'style' => 'primaire'])
        ->and($boutons[1]->data)->toMatchArray(['label' => 'Nous contacter', 'url' => '/contact', 'style' => 'secondaire']);
});

it('ne cree aucun bouton quand les reglages n en ont pas', function () {
    adminUser();
    hcpReglages(['cta_primary_label' => null, 'cta_primary_target' => null, 'cta_secondary_label' => null, 'cta_secondary_target' => null]);

    hcpLance();

    expect(hcpTypes(hcpPage()))->toBe(['banniere_hero', 'colonnes', 'sliders']);
});

it('ignore un lien dangereux et le signale', function () {
    adminUser();
    hcpReglages(['cta_primary_target' => 'javascript:alert(1)']);

    $this->artisan('home:create-page')
        ->expectsOutputToContain('javascript:alert(1)')
        ->assertExitCode(0);

    expect(hcpPage()->blocks()->where('type', 'bouton')->count())->toBe(1);
});

it('cree les trois colonnes Notre mission avec un texte par colonne', function () {
    adminUser();
    hcpReglages();

    hcpLance();

    $colonnes = hcpPage()->blocks()->where('type', 'colonnes')->firstOrFail();
    $enfants = $colonnes->children()->orderBy('slot_index')->get();

    expect($colonnes->data)->toMatchArray(['title' => '', 'etiquette' => 'Notre mission', 'column_count' => 3])
        ->and($enfants->pluck('slot_index')->all())->toBe([0, 1, 2])
        ->and($enfants->pluck('type')->unique()->all())->toBe(['texte'])
        ->and($enfants->pluck('data.title')->all())->toBe(['Fiable', 'Structurée', 'Accessible']);
});

it('ajoute un bloc sliders avec les valeurs par defaut', function () {
    adminUser();
    hcpReglages();

    hcpLance();

    $sliders = hcpPage()->blocks()->where('type', 'sliders')->firstOrFail();
    expect(triParCles($sliders->data))->toBe(triParCles(['etiquette' => 'Actualités en images', 'max_slides' => 5, 'autoplay' => true, 'autoplay_interval' => 5]));
});

it('cree la banniere a fond uni, sans image', function () {
    adminUser();
    hcpReglages();

    hcpLance();

    $hero = hcpPage()->blocks()->where('type', 'banniere_hero')->firstOrFail();
    expect($hero->data['fond'])->toBe('uni')
        ->and($hero->media()->count())->toBe(0);
});

it('reprend le texte d accroche hero_eyebrow comme surtitre de la banniere', function () {
    adminUser();
    hcpReglages(['hero_eyebrow' => 'Bienvenue']);

    $this->artisan('home:create-page')
        ->doesntExpectOutputToContain('non repris')
        ->assertExitCode(0);

    $hero = hcpPage()->blocks()->where('type', 'banniere_hero')->firstOrFail();
    expect($hero->data['surtitre'])->toBe('Bienvenue');
});

it('laisse le surtitre vide sans texte d accroche', function () {
    adminUser();
    hcpReglages(['hero_eyebrow' => '']);

    hcpLance();

    $hero = hcpPage()->blocks()->where('type', 'banniere_hero')->firstOrFail();
    expect($hero->data['surtitre'])->toBe('');
});

it('tronque a 100 caracteres un texte d accroche trop long et le signale', function () {
    adminUser();
    hcpReglages(['hero_eyebrow' => str_repeat('a', 150)]);

    $this->artisan('home:create-page')
        ->expectsOutputToContain('tronqué')
        ->assertExitCode(0);

    $hero = hcpPage()->blocks()->where('type', 'banniere_hero')->firstOrFail();
    expect(mb_strlen($hero->data['surtitre']))->toBe(100);
});

it('produit des donnees que les regles du builder acceptent pour chaque bloc', function () {
    adminUser();
    hcpReglages();

    hcpLance();

    foreach (PageBlock::where('page_id', hcpPage()->id)->get() as $block) {
        $validator = Validator::make($block->data, BlockRegistry::rulesFor($block->type)->rules(false));

        expect($validator->errors()->all())->toBe([], 'bloc '.$block->type);
    }
});

it('refuse de creer une seconde page Accueil sans --force', function () {
    adminUser();
    hcpReglages();
    hcpLance();

    $this->artisan('home:create-page')->assertExitCode(1);

    expect(Page::where('title', 'Accueil')->count())->toBe(1);
});

it('cree une seconde page avec --force, sous une autre adresse', function () {
    adminUser();
    hcpReglages();
    hcpLance();

    hcpLance(['--force' => true]);

    expect(Page::where('title', 'Accueil')->pluck('slug')->sort()->values()->all())->toBe(['accueil', 'accueil-1']);
});

it('n affiche pas la page tant qu elle est en brouillon', function () {
    adminUser();
    hcpReglages();
    hcpLance();

    $this->get('/pages/accueil')->assertNotFound();
});

it('refuse de creer la page sans aucun utilisateur', function () {
    $this->artisan('home:create-page')->assertExitCode(1);

    expect(Page::count())->toBe(0);
});

it('donne une page d accueil complete une fois publiee et choisie', function () {
    adminUser();
    hcpReglages();
    Slider::create(['title' => 'Diapo de test', 'image' => 'sliders/hcp.jpg', 'order' => 1, 'is_active' => true]);
    hcpLance();

    $page = hcpPage();
    $page->update(['is_published' => true]);
    SiteSetting::current()->update(['home_page_id' => $page->id]);

    $this->get('/')
        ->assertOk()
        ->assertViewIs('public.pages.home')
        ->assertSee('Savoir fiable sur le climat')
        ->assertSee('Lire les articles')
        ->assertSee('Notre mission')
        ->assertSee('Structurée')
        ->assertSee('Diapo de test');
});
