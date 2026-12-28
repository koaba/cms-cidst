<?php

use App\Blocks\BlockRegistry;
use App\Blocks\Rules\SlidersRules;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\Slider;
use App\Services\PageBuilder\BlockFieldCatalog;
use App\Services\PageBuilder\BlockSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->page = Page::factory()->create();
});

function pbslSave($test, array $blocks)
{
    return $test->actingAs(adminUser())
        ->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => $blocks]);
}

function pbslSliders(int $count, int $inactive = 0): void
{
    foreach (range(1, $count + $inactive) as $i) {
        Slider::create([
            'title' => 'Diapo numero '.$i,
            'image' => 'sliders/pbsl-'.$i.'.jpg',
            'order' => $i,
            'is_active' => $i <= $count,
        ]);
    }
}

function pbslBloc(Page $page, array $data = [], int $order = 0)
{
    return $page->blocks()->create(['type' => 'sliders', 'data' => $data, 'order' => $order]);
}

it('enregistre le type sliders dans le registre et la config, hors colonnes', function () {
    expect(BlockRegistry::types())->toContain('sliders')
        ->and(config('page_blocks.types'))->toHaveKey('sliders')
        ->and(BlockSyncService::editableTypes())->toContain('sliders')
        ->and(BlockSyncService::nestableTypes())->not->toContain('sliders');
});

it('accepte un nombre de diapositives de 1 a 10', function (int $max) {
    $v = Validator::make(['max_slides' => $max], (new SlidersRules)->rules(true));

    expect($v->fails())->toBeFalse();
})->with([1, 5, 10]);

it('refuse un nombre de diapositives hors de 1 a 10', function (int $max) {
    $v = Validator::make(['max_slides' => $max], (new SlidersRules)->rules(true));

    expect($v->fails())->toBeTrue()
        ->and($v->errors()->keys())->toContain('max_slides');
})->with([0, 11, -3]);

it('refuse une duree hors de 2 a 30 secondes', function (int $seconds) {
    $v = Validator::make(['autoplay_interval' => $seconds], (new SlidersRules)->rules(true));

    expect($v->errors()->keys())->toContain('autoplay_interval');
})->with([1, 31]);

it('decrit le bloc sliders dans le catalogue, avec 5 diapositives par defaut', function () {
    $definition = BlockFieldCatalog::for('sliders');

    expect(array_column($definition['fields'], 'key'))->toBe(['etiquette', 'max_slides', 'autoplay', 'autoplay_interval'])
        ->and($definition['defaults']['max_slides'])->toBe(5)
        ->and($definition['defaults']['autoplay'])->toBeTrue()
        ->and(array_column($definition['design']['fields'], 'key'))->toBe(['width', 'padding', 'background']);
});

it('enregistre un bloc sliders depuis le builder avec des valeurs numeriques', function () {
    pbslSave($this, [[
        'type' => 'sliders',
        'data' => ['max_slides' => '3', 'autoplay' => true, 'autoplay_interval' => '6', 'design' => ['padding' => 'lg']],
    ]])->assertOk();

    expect(triParCles($this->page->blocks()->firstOrFail()->data))->toBe(triParCles([
        'max_slides' => 3, 'autoplay' => true, 'autoplay_interval' => 6, 'design' => ['padding' => 'lg'],
    ]));
});

it('refuse un nombre de diapositives invalide sur le bon champ du builder', function () {
    pbslSave($this, [['type' => 'sliders', 'data' => ['max_slides' => 11]]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.max_slides']);

    expect($this->page->blocks()->count())->toBe(0);
});

it('affiche seulement les sliders actifs, dans l ordre, jusqu au maximum du bloc', function () {
    pbslSliders(4, inactive: 1);
    pbslBloc($this->page, ['max_slides' => 2]);

    $this->get(route('pages.show', $this->page))
        ->assertOk()
        ->assertSee('Diapo numero 1')
        ->assertSee('Diapo numero 2')
        ->assertDontSee('Diapo numero 3')
        ->assertDontSee('Diapo numero 5');
});

it('prend 5 diapositives quand le bloc ne precise pas de maximum', function () {
    pbslSliders(7);
    pbslBloc($this->page);

    $this->get(route('pages.show', $this->page))
        ->assertSee('Diapo numero 5')
        ->assertDontSee('Diapo numero 6');
});

it('donne un identifiant different a chaque bloc sliders de la page', function () {
    pbslSliders(2);
    $a = pbslBloc($this->page, ['max_slides' => 2], 0);
    $b = pbslBloc($this->page, ['max_slides' => 1], 1);

    $this->get(route('pages.show', $this->page))
        ->assertSee('id="sliders-'.$a->id.'"', false)
        ->assertSee('id="sliders-'.$b->id.'"', false);
});

it('charge les sliders en une seule requete meme avec plusieurs blocs', function () {
    pbslSliders(3);
    pbslBloc($this->page, ['max_slides' => 3], 0);
    pbslBloc($this->page, ['max_slides' => 2], 1);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('pages.show', $this->page))->assertOk();

    $sql = collect(DB::getQueryLog())->filter(fn (array $q) => preg_match('/from\s+[`"]?sliders[`"]?/i', $q['query']));

    expect($sql)->toHaveCount(1);
});

it('ne charge aucun slider quand la page n a pas de bloc sliders', function () {
    pbslSliders(2);
    $this->page->blocks()->create(['type' => 'texte', 'data' => ['title' => '', 'content' => 'Bonjour'], 'order' => 0]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('pages.show', $this->page))->assertOk();

    $sql = collect(DB::getQueryLog())->filter(fn (array $q) => preg_match('/from\s+[`"]?sliders[`"]?/i', $q['query']));

    expect($sql)->toHaveCount(0);
});

it('n affiche rien quand aucun slider n est actif', function () {
    pbslBloc($this->page);

    $this->get(route('pages.show', $this->page))
        ->assertOk()
        ->assertDontSee('sliders-block', false);
});

it('respecte prefers-reduced-motion et propose une pause quand le defilement est automatique', function () {
    pbslSliders(3);
    pbslBloc($this->page, ['autoplay' => true, 'autoplay_interval' => 7]);

    $this->get(route('pages.show', $this->page))
        ->assertSee('prefers-reduced-motion', false)
        ->assertSee('data-interval="7"', false)
        ->assertSee('aria-label="Mettre en pause le défilement"', false);
});

it('n anime pas et ne propose pas de pause quand le defilement est coupe', function () {
    pbslSliders(3);
    pbslBloc($this->page, ['autoplay' => false]);

    $this->get(route('pages.show', $this->page))
        ->assertSee('data-autoplay="false"', false)
        ->assertDontSee('aria-label="Mettre en pause', false);
});

it('masque aux technologies d assistance les diapositives non affichees', function () {
    pbslSliders(3);
    pbslBloc($this->page);

    $html = $this->get(route('pages.show', $this->page))->getContent();

    expect(substr_count($html, 'aria-roledescription="diapositive"'))->toBe(3)
        ->and(substr_count($html, 'aria-hidden="true" inert'))->toBe(2);
});

it('n affiche ni points ni script avec une seule diapositive', function () {
    pbslSliders(1);
    pbslBloc($this->page);

    $this->get(route('pages.show', $this->page))
        ->assertSee('Diapo numero 1')
        ->assertDontSee('data-slider-dot', false)
        ->assertDontSee('prefers-reduced-motion', false);
});

it('affiche le bloc sliders sur la page d accueil choisie', function () {
    pbslSliders(2);
    pbslBloc($this->page, ['max_slides' => 2]);
    SiteSetting::current()->update(['home_page_id' => $this->page->id]);

    $this->get('/')
        ->assertOk()
        ->assertViewIs('public.pages.home')
        ->assertSee('Diapo numero 1')
        ->assertSee('Diapo numero 2');
});

it('applique les options de design du bloc sliders', function () {
    pbslSliders(2);
    pbslBloc($this->page, ['design' => ['padding' => 'lg']]);

    $this->get(route('pages.show', $this->page))->assertSee('py-12', false);
});

it('rend la vue sans variable $sliders en repli sur une requete', function () {
    pbslSliders(2);
    $block = pbslBloc($this->page, ['max_slides' => 1]);

    $html = view('pages.blocks._sliders', ['data' => $block->data, 'media' => collect(), 'block' => $block])->render();

    expect($html)->toContain('Diapo numero 1')->not->toContain('Diapo numero 2');
});
