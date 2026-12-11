<?php

use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Regles de validation des blocs simples, testees par le chemin reel du Builder.
 * Ces cas etaient jusqu'ici couverts seulement par l'editeur classique (PageBlock*Test), qui va etre supprime.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->page = Page::factory()->create();
});

function brbSave($test, string $type, array $data)
{
    return $test->actingAs(adminUser())
        ->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => [['type' => $type, 'data' => $data]]]);
}

function brbBloc($test)
{
    return $test->page->blocks()->firstOrFail();
}

// --- bouton ---

it('enregistre un bouton avec libelle, lien et style', function () {
    brbSave($this, 'bouton', ['label' => 'Lire', 'url' => '/contact', 'style' => 'outline', 'new_tab' => true])->assertOk();

    expect(brbBloc($this)->data)->toMatchArray(['label' => 'Lire', 'url' => '/contact', 'style' => 'outline', 'new_tab' => true]);
});

it('refuse un bouton sans libelle ou sans lien', function (string $manquant) {
    $data = ['label' => 'Lire', 'url' => '/contact'];
    unset($data[$manquant]);

    brbSave($this, 'bouton', $data)->assertStatus(422)->assertJsonValidationErrors(['blocks.0.data.'.$manquant]);

    expect($this->page->blocks()->count())->toBe(0);
})->with(['label', 'url']);

it('refuse un style de bouton inconnu', function () {
    brbSave($this, 'bouton', ['label' => 'Lire', 'url' => '/contact', 'style' => 'gras'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.style']);
});

it('refuse un lien de bouton dangereux', function (string $url) {
    brbSave($this, 'bouton', ['label' => 'Lire', 'url' => $url])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.url']);
})->with(['javascript:alert(1)', 'data:text/html,x', '//exemple.org']);

it('stocke new_tab a false quand il n est pas coche', function () {
    brbSave($this, 'bouton', ['label' => 'Lire', 'url' => '/contact'])->assertOk();

    expect(brbBloc($this)->data['new_tab'])->toBeFalse();
});

// --- citation ---

it('enregistre une citation avec ou sans auteur', function () {
    brbSave($this, 'citation', ['content' => 'Savoir, c\'est pouvoir.'])->assertOk();

    expect(brbBloc($this)->data)->toMatchArray(['content' => 'Savoir, c\'est pouvoir.']);
});

it('refuse une citation sans contenu', function () {
    brbSave($this, 'citation', ['author' => 'Anonyme'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.content']);
});

// --- separateur ---

it('enregistre un separateur avec un style valide ou sans style', function (?string $style) {
    brbSave($this, 'separateur', $style === null ? [] : ['style' => $style])->assertOk();

    expect($this->page->blocks()->count())->toBe(1);
})->with(['fin', 'epais', null]);

it('refuse un style de separateur inconnu', function () {
    brbSave($this, 'separateur', ['style' => 'pointille'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.style']);
});

// --- texte ---

it('enregistre un texte avec ou sans titre', function (array $data) {
    brbSave($this, 'texte', $data + ['content' => 'Un paragraphe.'])->assertOk();

    expect(brbBloc($this)->data['content'])->toBe('Un paragraphe.');
})->with([[[]], [['title' => 'Un titre']]]);

it('refuse un texte sans contenu', function () {
    brbSave($this, 'texte', ['title' => 'Seul'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.content']);
});

it('modifie un texte existant sans en creer un second', function () {
    brbSave($this, 'texte', ['content' => 'Avant'])->assertOk();
    $id = brbBloc($this)->id;

    $this->actingAs(adminUser())
        ->postJson(route('admin.pages.builder.save', $this->page), [
            'blocks' => [['id' => $id, 'type' => 'texte', 'data' => ['content' => 'Apres']]],
        ])->assertOk();

    expect($this->page->blocks()->count())->toBe(1)
        ->and(brbBloc($this)->data['content'])->toBe('Apres');
});

// --- colonnes ---

it('refuse un nombre de colonnes hors de 2 a 6', function (int $count) {
    brbSave($this, 'colonnes', ['column_count' => $count])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['blocks.0.data.column_count']);
})->with([1, 7]);
