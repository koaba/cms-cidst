<?php

use App\Models\Media;
use App\Models\Page;
use App\Services\PageBuilder\BlockFieldCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * Lot H3a bis : surtitre optionnel de la banniere_hero (petit texte au-dessus du titre, ex. « Bienvenue »).
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Storage::fake('public');
    $this->page = Page::factory()->create();
});

function phsuSave($test, array $data)
{
    return $test->actingAs(adminUser())->postJson(
        route('admin.pages.builder.save', $test->page),
        ['blocks' => [['type' => 'banniere_hero', 'data' => ['titre' => 'Titre', 'fond' => 'uni'] + $data]]]
    );
}

function phsuRender(array $data): string
{
    return view('pages.blocks._banniere_hero', [
        'media' => Collection::make([Media::factory()->make(['path' => 'a/hero.jpg'])]),
        'data' => ['titre' => 'Titre', 'fond' => 'uni'] + $data,
    ])->render();
}

it('enregistre le surtitre de la banniere hero', function () {
    phsuSave($this, ['surtitre' => 'Bienvenue'])->assertOk();

    expect($this->page->blocks()->firstOrFail()->data['surtitre'])->toBe('Bienvenue');
});

it('accepte une banniere hero sans surtitre', function () {
    phsuSave($this, [])->assertOk();
});

it('refuse un surtitre de plus de 100 caracteres', function () {
    phsuSave($this, ['surtitre' => str_repeat('a', 101)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('blocks.0.data.surtitre');
});

it('propose le champ surtitre dans le catalogue du Builder', function () {
    $definition = BlockFieldCatalog::for('banniere_hero');

    expect(collect($definition['fields'])->pluck('key'))->toContain('surtitre')
        ->and($definition['defaults']['surtitre'])->toBe('');
});

it('affiche le surtitre au-dessus du titre', function () {
    $html = phsuRender(['surtitre' => 'Bienvenue']);

    expect($html)->toContain('Bienvenue')
        ->and(strpos($html, 'Bienvenue'))->toBeLessThan(strpos($html, '<h1'));
});

it('n affiche aucun surtitre quand il est vide', function () {
    expect(substr_count(phsuRender(['surtitre' => '']), '<p'))->toBe(0);
});
