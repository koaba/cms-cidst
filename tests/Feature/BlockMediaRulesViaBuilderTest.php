<?php

use App\Models\Media;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * Regles des blocs banniere_hero et galerie, testees par le chemin reel du Builder.
 * Ces cas etaient jusqu'ici couverts seulement par l'editeur classique (PageBlock*Test), qui va etre supprime.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Storage::fake('public');
    $this->page = Page::factory()->create();
});

function bmrSave($test, array $block)
{
    return $test->actingAs(adminUser())
        ->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => [$block]]);
}

function bmrHero(array $data, ?int $mediaId = null): array
{
    return ['type' => 'banniere_hero', 'media_id' => $mediaId ?? Media::factory()->create()->id, 'data' => $data];
}

function bmrGalerie(array $data): array
{
    return [
        'type' => 'galerie',
        'data' => $data,
        'media_items' => [['id' => Media::factory()->create()->id, 'alt' => null, 'caption' => null]],
    ];
}

// --- banniere_hero ---

it('enregistre une banniere hero avec son bouton et son opacite', function () {
    bmrSave($this, bmrHero([
        'titre' => 'Bienvenue',
        'sous_titre' => 'Sous-titre',
        'bouton_texte' => 'En savoir plus',
        'bouton_url' => 'https://example.com',
        'overlay_opacity' => '65',
    ]))->assertOk();

    $data = $this->page->blocks()->firstOrFail()->data;

    expect($data)->toMatchArray([
        'titre' => 'Bienvenue',
        'bouton_texte' => 'En savoir plus',
        'bouton_url' => 'https://example.com',
        'overlay_opacity' => 65,
    ]);
});

it('refuse une banniere hero sans titre', function () {
    bmrSave($this, bmrHero(['sous_titre' => 'Sans titre']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.titre']);

    expect($this->page->blocks()->count())->toBe(0);
});

it('exige un lien quand le bouton de la banniere hero a un texte', function () {
    bmrSave($this, bmrHero(['titre' => 'Bouton', 'bouton_texte' => 'Cliquez']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.bouton_url']);

    expect($this->page->blocks()->count())->toBe(0);
});

// --- galerie ---

it('refuse une galerie sans mise en page ou avec une mise en page inconnue', function (array $data) {
    bmrSave($this, bmrGalerie($data))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.layout']);

    expect($this->page->blocks()->count())->toBe(0);
})->with([
    'sans mise en page' => [[]],
    'mise en page inconnue' => [['layout' => 'mosaique']],
]);

it('refuse un intervalle de carrousel hors de 2 a 30 secondes', function (string $seconds) {
    bmrSave($this, bmrGalerie(['layout' => 'carousel', 'autoplay' => true, 'autoplay_interval' => $seconds]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.autoplay_interval']);

    expect($this->page->blocks()->count())->toBe(0);
})->with(['1', '31']);

it('caste l intervalle du carrousel en entier', function () {
    bmrSave($this, bmrGalerie(['layout' => 'carousel', 'autoplay' => '1', 'autoplay_interval' => '10']))->assertOk();

    $data = $this->page->blocks()->firstOrFail()->data;

    expect($data['autoplay'])->toBeTrue()
        ->and($data['autoplay_interval'])->toBeInt()->toBe(10);
});

it('applique 4 secondes quand l intervalle du carrousel est absent', function () {
    bmrSave($this, bmrGalerie(['layout' => 'carousel']))->assertOk();

    expect($this->page->blocks()->firstOrFail()->data['autoplay_interval'])->toBe(4);
});

it('affiche sans erreur une page publique avec une galerie carrousel autoplay et plusieurs images', function () {
    $page = Page::factory()->create(['is_published' => true]);

    $block = PageBlock::create([
        'page_id' => $page->id,
        'type' => 'galerie',
        'data' => ['layout' => 'carousel', 'autoplay' => true, 'autoplay_interval' => 5],
        'order' => 1,
    ]);

    foreach (['a.jpg', 'b.jpg'] as $i => $name) {
        $media = Media::create([
            'path' => 'pages/'.$name,
            'original_name' => $name,
            'mime_type' => 'image/jpeg',
            'size' => 1000,
            'type' => 'image',
        ]);
        $block->media()->attach($media->id, ['order' => $i]);
    }

    $this->get(route('pages.show', $page))
        ->assertOk()
        ->assertSee('carousel-'.$block->id, false);
});
