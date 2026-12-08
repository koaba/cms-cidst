<?php

use App\Models\Media;
use App\Models\Page;
use App\Models\PageBlock;
use App\Services\PageBuilder\BlockSyncService;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->admin = adminUser();
    $this->page = Page::factory()->create();
});

function pbcSave($test, array $blocks, ?object $user = null, array $extra = [])
{
    return $test->actingAs($user ?? $test->admin)
        ->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => $blocks] + $extra);
}

function pbcTexte(string $content, int $slot, ?int $id = null): array
{
    return ['id' => $id, 'type' => 'texte', 'slot_index' => $slot, 'data' => ['title' => null, 'content' => $content]];
}

function pbcColonnes(int $count, array $children, ?int $id = null): array
{
    return ['id' => $id, 'type' => 'colonnes', 'data' => ['title' => 'Mes colonnes', 'column_count' => $count], 'children' => $children];
}

function pbcVersion($test): string
{
    $version = null;

    $test->actingAs($test->admin)->get(route('admin.pages.builder.show', $test->page))
        ->assertViewHas('builder', function (array $builder) use (&$version) {
            $version = $builder['version'];

            return true;
        });

    return $version;
}

it('decrit les colonnes comme un bloc conteneur editable et liste les types imbricables', function () {
    $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', function (array $builder) {
            expect($builder['types']['colonnes']['creatable'])->toBeTrue()
                ->and($builder['types']['colonnes']['container'])->toBe('columns')
                ->and($builder['nestableTypes'])->toBe(BlockSyncService::nestableTypes())
                ->and($builder['nestableTypes'])->not->toContain('colonnes', 'banniere_hero');

            return true;
        });
});

it('expose les enfants des colonnes par colonne puis par ordre, sans les verrouiller', function () {
    $cols = $this->page->blocks()->create(['type' => 'colonnes', 'data' => ['column_count' => 2], 'order' => 0]);
    $b = $this->page->blocks()->create(['type' => 'texte', 'data' => ['content' => 'B'], 'order' => 0, 'parent_id' => $cols->id, 'slot_index' => 1]);
    $a = $this->page->blocks()->create(['type' => 'texte', 'data' => ['content' => 'A'], 'order' => 1, 'parent_id' => $cols->id, 'slot_index' => 0]);

    $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', function (array $builder) use ($cols, $a, $b) {
            $block = $builder['blocks'][0];

            expect($block['id'])->toBe($cols->id)
                ->and($block['locked'])->toBeFalse()
                ->and(array_column($block['children'], 'id'))->toBe([$a->id, $b->id])
                ->and(array_column($block['children'], 'slot_index'))->toBe([0, 1])
                ->and($block['children'][0]['data']['content'])->toBe('A');

            return true;
        });
});

it('cree des colonnes avec leurs enfants, ordonnes dans chaque colonne', function () {
    $response = pbcSave($this, [pbcColonnes(2, [pbcTexte('A1', 0), pbcTexte('B1', 1), pbcTexte('A2', 0)])])->assertOk();

    $cols = $this->page->blocks()->whereNull('parent_id')->firstOrFail();
    $children = $cols->children()->reorder('slot_index')->orderBy('order')->get();

    expect($cols->data)->toBe(['title' => 'Mes colonnes', 'column_count' => 2])
        ->and($children->map(fn (PageBlock $c) => [$c->slot_index, $c->order, $c->data['content']])->all())
        ->toBe([[0, 0, 'A1'], [0, 1, 'A2'], [1, 0, 'B1']])
        ->and($children->pluck('page_id')->unique()->all())->toBe([$this->page->id])
        ->and($response->json('blocks.0.children'))->toHaveCount(3);
});

it('modifie, deplace, reordonne et retire des enfants en gardant leurs ids', function () {
    pbcSave($this, [pbcColonnes(3, [pbcTexte('A', 0), pbcTexte('B', 0), pbcTexte('C', 1)])])->assertOk();
    $cols = $this->page->blocks()->whereNull('parent_id')->firstOrFail();
    [$a, $b, $c] = $cols->children()->reorder('slot_index')->orderBy('order')->get()->all();

    pbcSave($this, [pbcColonnes(3, [
        pbcTexte('B modifie', 0, $b->id),
        pbcTexte('A deplace', 2, $a->id),
    ], $cols->id)])->assertOk();

    expect($b->fresh()->data['content'])->toBe('B modifie')
        ->and($b->fresh()->slot_index)->toBe(0)
        ->and($a->fresh()->slot_index)->toBe(2)
        ->and($a->fresh()->id)->toBe($a->id)
        ->and(PageBlock::find($c->id))->toBeNull()
        ->and($cols->children()->count())->toBe(2);
});

it('laisse les enfants intacts quand la cle children est absente', function () {
    pbcSave($this, [pbcColonnes(2, [pbcTexte('A', 0)])])->assertOk();
    $cols = $this->page->blocks()->whereNull('parent_id')->firstOrFail();

    pbcSave($this, [['id' => $cols->id, 'type' => 'colonnes', 'data' => ['title' => 'Nouveau titre', 'column_count' => 2]]])->assertOk();

    expect($cols->fresh()->data['title'])->toBe('Nouveau titre')
        ->and($cols->children()->count())->toBe(1);
});

it('refuse un type non imbricable dans une colonne, dont les colonnes elles-memes', function (string $type) {
    pbcSave($this, [pbcColonnes(2, [['type' => $type, 'slot_index' => 0, 'data' => []]])])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.children.0.type');

    expect($this->page->blocks()->count())->toBe(0);
})->with(['colonnes', 'banniere_hero', 'accordeon']);

it('refuse un enfant invalide en indiquant son chemin, sans rien ecrire', function () {
    pbcSave($this, [pbcColonnes(2, [pbcTexte('ok', 0), pbcTexte('', 1)])])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.children.1.data.content');

    expect($this->page->blocks()->count())->toBe(0);
});

it('refuse un enfant place dans une colonne qui n existe pas, ou la reduction d un nombre de colonnes encore utilisees', function () {
    pbcSave($this, [pbcColonnes(2, [pbcTexte('A', 2)])])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.data.column_count');

    pbcSave($this, [pbcColonnes(3, [pbcTexte('A', 2)])])->assertOk();
    $cols = $this->page->blocks()->whereNull('parent_id')->firstOrFail();
    $child = $cols->children()->firstOrFail();

    pbcSave($this, [pbcColonnes(2, [pbcTexte('A', 2, $child->id)], $cols->id)])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.data.column_count');

    expect($cols->fresh()->data['column_count'])->toBe(3);
});

it('refuse un id d enfant qui n appartient pas a ce bloc colonnes', function () {
    pbcSave($this, [pbcColonnes(2, [pbcTexte('A', 0)])])->assertOk();
    $mine = $this->page->blocks()->whereNull('parent_id')->firstOrFail();

    $other = $this->page->blocks()->create(['type' => 'colonnes', 'data' => ['column_count' => 2], 'order' => 5]);
    $foreign = $this->page->blocks()->create(['type' => 'texte', 'data' => ['content' => 'Autre'], 'order' => 0, 'parent_id' => $other->id, 'slot_index' => 0]);

    pbcSave($this, [pbcColonnes(2, [pbcTexte('Pirate', 0, $foreign->id)], $mine->id)])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.children.0.id');

    expect($foreign->fresh()->data['content'])->toBe('Autre');
});

it('supprime les enfants avec leur bloc colonnes', function () {
    pbcSave($this, [pbcColonnes(2, [pbcTexte('A', 0), pbcTexte('B', 1)])])->assertOk();

    pbcSave($this, [])->assertOk();

    expect(PageBlock::count())->toBe(0);
});

it('cree un enfant galerie avec ses images dans une colonne', function () {
    $images = Media::factory()->count(2)->create();

    pbcSave($this, [pbcColonnes(2, [[
        'type' => 'galerie', 'slot_index' => 1,
        'data' => ['layout' => 'grid'],
        'media_items' => [['id' => $images[0]->id], ['id' => $images[1]->id, 'alt' => 'Deux']],
    ]])])->assertOk();

    $gallery = PageBlock::where('type', 'galerie')->firstOrFail();

    expect($gallery->slot_index)->toBe(1)
        ->and($gallery->media()->pluck('media.id')->all())->toBe([$images[0]->id, $images[1]->id]);
});

it('change la version quand un enfant change, et demande le code a Publication pour retirer un enfant', function () {
    setDeleteCode('4242');
    pbcSave($this, [pbcColonnes(2, [pbcTexte('A', 0), pbcTexte('B', 1)])])->assertOk();
    $cols = $this->page->blocks()->whereNull('parent_id')->firstOrFail();
    $first = $cols->children()->reorder('slot_index')->firstOrFail();
    $v1 = pbcVersion($this);

    $first->update(['data' => ['title' => null, 'content' => 'A modifie']]);
    expect(pbcVersion($this))->not->toBe($v1);

    $payload = [pbcColonnes(2, [pbcTexte('A modifie', 0, $first->id)], $cols->id)];

    pbcSave($this, $payload, publicationUser())->assertStatus(422)->assertJsonValidationErrors('delete_code');
    expect($cols->children()->count())->toBe(2);

    pbcSave($this, $payload, publicationUser(), ['delete_code' => '4242'])->assertOk();
    expect($cols->children()->count())->toBe(1);
});
