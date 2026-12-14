<?php

use App\Models\Media;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * Lot H3a : la banniere_hero peut avoir un fond uni (sans image).
 * Sans le champ « fond », l'image reste obligatoire a la creation (comportement historique).
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Storage::fake('public');
    $this->page = Page::factory()->create();
});

function phsiSave($test, array $block)
{
    return $test->actingAs(adminUser())
        ->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => [$block]]);
}

it('cree une banniere hero a fond uni sans image', function () {
    phsiSave($this, ['type' => 'banniere_hero', 'data' => ['titre' => 'Bienvenue', 'fond' => 'uni']])->assertOk();

    $block = $this->page->blocks()->firstOrFail();

    expect($block->data['fond'])->toBe('uni')
        ->and($block->media()->count())->toBe(0);
});

it('exige toujours une image pour une banniere hero a fond image', function (array $data) {
    phsiSave($this, ['type' => 'banniere_hero', 'data' => ['titre' => 'Bienvenue'] + $data])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('blocks.0.media_id');

    expect($this->page->blocks()->count())->toBe(0);
})->with([
    'fond image' => [['fond' => 'image']],
    'fond absent' => [[]],
]);

it('refuse un fond inconnu', function () {
    phsiSave($this, ['type' => 'banniere_hero', 'data' => ['titre' => 'Bienvenue', 'fond' => 'degrade']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('blocks.0.data.fond');
});

it('propose le champ fond dans le catalogue du Builder', function () {
    $keys = collect(\App\Services\PageBuilder\BlockFieldCatalog::for('banniere_hero')['fields'])->pluck('key');

    expect($keys)->toContain('fond')
        ->and(\App\Services\PageBuilder\BlockFieldCatalog::for('banniere_hero')['defaults']['fond'])->toBe('image');
});

it('n affiche pas l image d une banniere hero a fond uni', function () {
    $html = view('pages.blocks._banniere_hero', [
        'media' => Collection::make([Media::factory()->make(['path' => 'a/hero.jpg'])]),
        'data' => ['titre' => 'Titre', 'fond' => 'uni'],
    ])->render();

    expect($html)->toContain('bg-cidst-secondary')->not->toContain('<img');
});
