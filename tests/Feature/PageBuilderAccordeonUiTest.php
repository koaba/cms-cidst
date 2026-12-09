<?php

use App\Blocks\BlockRegistry;
use App\Models\Page;
use App\Models\User;
use App\Services\PageBuilder\BlockFieldCatalog;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Super Admin']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    $this->page = Page::factory()->create();
});

it('decrit pour les items de l accordeon les memes champs que les regles de l item', function () {
    $fieldKeys = array_column(BlockFieldCatalog::for('accordeon')['itemFields'], 'key');
    $ruleKeys = array_keys(BlockRegistry::rulesFor('accordeon_item')->rules(false));

    expect($fieldKeys)->toEqualCanonicalizing($ruleKeys);
});

it('marque le titre de l item comme obligatoire comme ses regles', function () {
    $title = collect(BlockFieldCatalog::for('accordeon')['itemFields'])->firstWhere('key', 'title');

    expect($title['required'])->toBeTrue()
        ->and(BlockRegistry::rulesFor('accordeon_item')->rules(false)['title'])->toContain('required');
});

it('expose le lien d edition du contenu de chaque item', function () {
    $accordeon = $this->page->blocks()->create(['type' => 'accordeon', 'data' => ['title' => 'FAQ'], 'order' => 0]);
    $item = $this->page->blocks()->create([
        'type' => 'accordeon_item', 'data' => ['title' => 'Q1'], 'order' => 0, 'slot_index' => 0, 'parent_id' => $accordeon->id,
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertOk()
        ->assertViewHas('builder', function (array $builder) use ($accordeon, $item) {
            $payload = $builder['blocks'][0]['children'][0];

            expect($builder['blocks'][0]['id'])->toBe($accordeon->id)
                ->and($payload['id'])->toBe($item->id)
                ->and($payload['editUrl'])->toBe(route('admin.pages.blocks.items.edit', [$this->page, $accordeon->id, $item->id]));

            return true;
        });
});

it('declare les items de l accordeon au builder', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', function (array $builder) {
            expect($builder['types']['accordeon']['itemFields'][0]['key'])->toBe('title');

            return true;
        });
});

it('affiche dans le builder la zone des items avec ses commandes', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertOk()
        ->assertSee('Ajouter un item', false)
        ->assertSee('Monter cet item', false)
        ->assertSee('Descendre cet item', false)
        ->assertSee('Supprimer cet item', false)
        ->assertSee('isAccordion(block)', false);
});

it('ne propose pas de choix de colonne pour un item de l accordeon', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertSee('x-if="currentIsColumnChild"', false)
        ->assertDontSee('current.parentUid && !currentIsItem', false);
});

// Lot 2d-2 : contenu d'un item dans l'inspecteur. Chaque marqueur est unique dans la vue.

it('affiche dans l inspecteur la zone du contenu d un item avec ses commandes', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertOk()
        ->assertSee('id="item-content" class="space-y-2 rounded-lg border border-cidst-border p-2" x-on:input.stop x-on:change.stop', false)
        ->assertSee('Ajouter un bloc dans l\'item', false)
        ->assertSee('Monter le bloc dans l\'item', false)
        ->assertSee('Descendre le bloc dans l\'item', false)
        ->assertSee('Retirer le bloc de l\'item', false)
        ->assertSee('addItemContent(current, $event.target.value)', false)
        ->assertSee('moveItemContent(current, content, -1)', false)
        ->assertSee('moveItemContent(current, content, 1)', false)
        ->assertSee('removeItemContent(current, content)', false);
});

it('propose un retour a l item, et non aux colonnes, pour un contenu d item', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertSee('x-if="currentIsItemContent"', false)
        ->assertSee('Retour à l\'item', false);
});

it('garde un acces a l editeur classique depuis un item enregistre', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertSee('Ouvrir l\'item dans l\'éditeur classique', false)
        ->assertDontSee('Modifier le contenu de l\'item', false);
});

it('declare au builder les types que l on peut ranger dans un item', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', function (array $builder) {
            expect($builder['nestableTypes'])->toContain('texte', 'pdf')
                ->and($builder['nestableTypes'])->not->toContain('colonnes')
                ->and($builder['nestableTypes'])->not->toContain('accordeon');

            return true;
        });
});
