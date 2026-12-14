<?php

use App\Models\Page;
use App\Models\Slider;
use App\Services\PageBuilder\BlockFieldCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;

/**
 * Lot H3b : petit titre de section optionnel (« // Notre mission ») sur les blocs colonnes et sliders.
 * L'editeur saisit « Notre mission » ; le prefixe « // » est ajoute par l'affichage.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->page = Page::factory()->create();
});

function pbetSave($test, array $block)
{
    return $test->actingAs(adminUser())
        ->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => [$block]]);
}

it('enregistre le petit titre des blocs colonnes et sliders', function (string $type, array $data) {
    pbetSave($this, ['type' => $type, 'data' => $data + ['etiquette' => 'Notre mission']])->assertOk();

    expect($this->page->blocks()->firstOrFail()->data['etiquette'])->toBe('Notre mission');
})->with([
    'colonnes' => ['colonnes', ['column_count' => 2]],
    'sliders' => ['sliders', []],
]);

it('refuse un petit titre de plus de 100 caracteres', function (string $type, array $data) {
    pbetSave($this, ['type' => $type, 'data' => $data + ['etiquette' => str_repeat('a', 101)]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('blocks.0.data.etiquette');
})->with([
    'colonnes' => ['colonnes', ['column_count' => 2]],
    'sliders' => ['sliders', []],
]);

it('propose le champ etiquette dans le catalogue des blocs colonnes et sliders', function (string $type) {
    $definition = BlockFieldCatalog::for($type);

    expect(array_column($definition['fields'], 'key'))->toContain('etiquette')
        ->and($definition['defaults']['etiquette'])->toBe('');
})->with(['colonnes', 'sliders']);

it('rend le composant section-label avec le prefixe // et rien quand il est vide', function () {
    expect(Blade::render('<x-section-label text="Notre mission" />'))
        ->toContain('// Notre mission')
        ->toContain('font-mono');

    expect(trim(Blade::render('<x-section-label text="" />')))->toBe('');
});

it('affiche le petit titre au-dessus du titre d un bloc colonnes', function () {
    $this->page->blocks()->create([
        'type' => 'colonnes',
        'data' => ['title' => 'Grand titre colonnes', 'column_count' => 2, 'etiquette' => 'Notre mission'],
        'order' => 0,
    ]);

    $html = $this->get(route('pages.show', $this->page))->assertOk()->getContent();

    expect($html)->toContain('// Notre mission')
        ->and(strpos($html, '// Notre mission'))->toBeLessThan(strpos($html, 'Grand titre colonnes'));
});

it('affiche le petit titre d un bloc sliders quand il a des diapositives', function () {
    Slider::create(['title' => 'Diapo', 'image' => 'sliders/pbet-1.jpg', 'order' => 1, 'is_active' => true]);
    $this->page->blocks()->create(['type' => 'sliders', 'data' => ['etiquette' => 'Actualites en images'], 'order' => 0]);

    $this->get(route('pages.show', $this->page))->assertOk()->assertSee('// Actualites en images', false);
});
