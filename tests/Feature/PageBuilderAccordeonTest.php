<?php

use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->admin = adminUser();
    $this->page = Page::factory()->create();
});

function pbaSave($test, array $blocks, ?object $user = null)
{
    return $test->actingAs($user ?? $test->admin)
        ->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => $blocks]);
}

function pbaTexte(string $content, ?int $id = null): array
{
    return ['id' => $id, 'type' => 'texte', 'data' => ['title' => null, 'content' => $content]];
}

/** Un item d'accordeon ; sans $children, la cle est absente (contenu intact). */
function pbaItem(string $title, ?array $children = null, ?int $id = null): array
{
    return ['id' => $id, 'type' => 'accordeon_item', 'data' => ['title' => $title]]
        + ($children === null ? [] : ['children' => $children]);
}

/** Un accordeon ; la position de chaque item devient son slot_index, comme dans le builder. */
function pbaAccordeon(array $items, ?int $id = null): array
{
    $items = array_map(fn (array $item, int $position) => ['slot_index' => $position] + $item, $items, array_keys($items));

    return ['id' => $id, 'type' => 'accordeon', 'data' => ['title' => 'FAQ'], 'children' => $items];
}

function pbaRoot($test): PageBlock
{
    return $test->page->blocks()->whereNull('parent_id')->firstOrFail();
}

/** @return Collection<int, PageBlock> */
function pbaItems($test): Collection
{
    return PageBlock::query()->where('parent_id', pbaRoot($test)->id)->orderBy('slot_index')->get();
}

/** @return list<string> */
function pbaContents(PageBlock $item): array
{
    return PageBlock::query()->where('parent_id', $item->id)->orderBy('order')->get()
        ->map(fn (PageBlock $content) => $content->data['content'])->all();
}

it('cree un accordeon avec ses items et leur contenu, dans l\'ordre', function () {
    $response = pbaSave($this, [pbaAccordeon([
        pbaItem('Question 1', [pbaTexte('A'), pbaTexte('B')]),
        pbaItem('Question 2', [pbaTexte('C')]),
    ])])->assertOk();

    $items = pbaItems($this);

    expect(pbaRoot($this)->data)->toBe(['title' => 'FAQ'])
        ->and($items->map(fn (PageBlock $item) => [$item->type, $item->slot_index, $item->order, $item->data['title']])->all())
        ->toBe([['accordeon_item', 0, 0, 'Question 1'], ['accordeon_item', 1, 1, 'Question 2']])
        ->and(pbaContents($items[0]))->toBe(['A', 'B'])
        ->and(pbaContents($items[1]))->toBe(['C'])
        ->and($this->page->blocks()->count())->toBe(6)
        ->and($response->json('blocks.0.children'))->toHaveCount(2)
        ->and($response->json('blocks.0.children.0.id'))->toBe($items[0]->id)
        ->and($response->json('blocks.0.children.0.children'))->toHaveCount(2)
        ->and($response->json('blocks.0.children.1.children'))->toHaveCount(1);
});

it('modifie, reordonne et retire des items et du contenu en gardant les ids', function () {
    pbaSave($this, [pbaAccordeon([
        pbaItem('Q1', [pbaTexte('A'), pbaTexte('B')]),
        pbaItem('Q2', [pbaTexte('C')]),
        pbaItem('Q3', [pbaTexte('D')]),
    ])])->assertOk();

    $cols = pbaRoot($this);
    [$q1, $q2, $q3] = pbaItems($this)->all();
    [$a, $b] = PageBlock::query()->where('parent_id', $q1->id)->orderBy('order')->get()->all();

    pbaSave($this, [pbaAccordeon([
        pbaItem('Q2 modifie', [pbaTexte('C2', PageBlock::query()->where('parent_id', $q2->id)->value('id')), pbaTexte('E')], $q2->id),
        pbaItem('Q1', [pbaTexte('B', $b->id)], $q1->id),
    ], $cols->id)])->assertOk();

    expect(pbaItems($this)->pluck('id')->all())->toBe([$q2->id, $q1->id])
        ->and($q2->fresh()->data['title'])->toBe('Q2 modifie')
        ->and($q2->fresh()->slot_index)->toBe(0)
        ->and($q1->fresh()->slot_index)->toBe(1)
        ->and(pbaContents($q2->fresh()))->toBe(['C2', 'E'])
        ->and(pbaContents($q1->fresh()))->toBe(['B'])
        ->and($b->fresh()->id)->toBe($b->id)
        ->and(PageBlock::find($a->id))->toBeNull()
        ->and(PageBlock::find($q3->id))->toBeNull()
        ->and(PageBlock::query()->where('parent_id', $q3->id)->count())->toBe(0);
});

it('laisse les items intacts quand la cle children est absente, et le contenu d\'un item quand la sienne l\'est', function () {
    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [pbaTexte('A')])])])->assertOk();
    $cols = pbaRoot($this);
    $item = pbaItems($this)->first();

    pbaSave($this, [['id' => $cols->id, 'type' => 'accordeon', 'data' => ['title' => 'Nouveau titre']]])->assertOk();

    expect($cols->fresh()->data['title'])->toBe('Nouveau titre')
        ->and(pbaItems($this))->toHaveCount(1)
        ->and(pbaContents($item))->toBe(['A']);

    pbaSave($this, [pbaAccordeon([pbaItem('Q1 renomme', null, $item->id)], $cols->id)])->assertOk();

    expect($item->fresh()->data['title'])->toBe('Q1 renomme')
        ->and(pbaContents($item))->toBe(['A']);
});

it('supprime l\'accordeon avec ses items et leur contenu', function () {
    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [pbaTexte('A')]), pbaItem('Q2', [pbaTexte('B')])])])->assertOk();

    expect($this->page->blocks()->count())->toBe(5);

    pbaSave($this, [])->assertOk();

    expect($this->page->blocks()->count())->toBe(0);
});

it('refuse un item sans titre en indiquant son chemin, sans rien ecrire', function () {
    pbaSave($this, [pbaAccordeon([pbaItem('ok', [pbaTexte('A')]), pbaItem('', [])])])
        ->assertUnprocessable()->assertJsonValidationErrors('blocks.0.children.1.data.title');

    expect($this->page->blocks()->count())->toBe(0);
});

it('refuse un contenu invalide dans un item en indiquant son chemin', function () {
    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [pbaTexte('ok'), pbaTexte('')])])])
        ->assertUnprocessable()->assertJsonValidationErrors('blocks.0.children.0.children.1.data.content');

    expect($this->page->blocks()->count())->toBe(0);
});

it('refuse un type non imbricable dans un item, dont les conteneurs', function (string $type) {
    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [['type' => $type, 'data' => []]])])])
        ->assertUnprocessable()->assertJsonValidationErrors('blocks.0.children.0.children.0.type');

    expect($this->page->blocks()->count())->toBe(0);
})->with(['colonnes', 'accordeon', 'banniere_hero']);

it('refuse un enfant direct qui n\'est pas un item', function () {
    pbaSave($this, [pbaAccordeon([['type' => 'texte', 'data' => ['content' => 'A']]])])
        ->assertUnprocessable()->assertJsonValidationErrors('blocks.0.children.0.type');

    expect($this->page->blocks()->count())->toBe(0);
});

it('refuse l\'id d\'un item ou d\'un bloc qui appartient a un autre accordeon', function () {
    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [pbaTexte('A')])])])->assertOk();
    $mine = pbaRoot($this);
    $myItem = pbaItems($this)->first();

    $other = $this->page->blocks()->create(['type' => 'accordeon', 'data' => ['title' => 'Autre'], 'order' => 5]);
    $otherItem = $this->page->blocks()->create(['type' => 'accordeon_item', 'data' => ['title' => 'X'], 'order' => 0, 'slot_index' => 0, 'parent_id' => $other->id]);
    $otherContent = $this->page->blocks()->create(['type' => 'texte', 'data' => ['content' => 'Autre'], 'order' => 0, 'slot_index' => 0, 'parent_id' => $otherItem->id]);

    pbaSave($this, [pbaAccordeon([pbaItem('Pirate', null, $otherItem->id)], $mine->id)])
        ->assertUnprocessable()->assertJsonValidationErrors('blocks.0.children.0.id');

    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [pbaTexte('Pirate', $otherContent->id)], $myItem->id)], $mine->id)])
        ->assertUnprocessable()->assertJsonValidationErrors('blocks.0.children.0.children.0.id');

    expect($otherItem->fresh()->data['title'])->toBe('X')
        ->and($otherContent->fresh()->data['content'])->toBe('Autre');
});

it('change la version quand le contenu d\'un item change', function () {
    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [pbaTexte('A')])])])->assertOk();
    $content = PageBlock::query()->where('parent_id', pbaItems($this)->first()->id)->firstOrFail();

    $version = fn () => $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->viewData('builder')['version'];

    $v1 = $version();
    $content->update(['data' => ['title' => null, 'content' => 'A modifie']]);

    expect($version())->not->toBe($v1);
});

it('demande le code a Publication pour retirer un item ou un bloc d\'item', function () {
    setDeleteCode('4242');
    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [pbaTexte('A'), pbaTexte('B')]), pbaItem('Q2', [])])])->assertOk();
    $cols = pbaRoot($this);
    [$q1, $q2] = pbaItems($this)->all();
    $first = PageBlock::query()->where('parent_id', $q1->id)->orderBy('order')->firstOrFail();

    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [pbaTexte('A', $first->id)], $q1->id)], $cols->id)], publicationUser())
        ->assertUnprocessable()->assertJsonValidationErrors('delete_code');

    expect(pbaItems($this))->toHaveCount(2)
        ->and(pbaContents($q1))->toBe(['A', 'B']);
});

it('expose les items et leur contenu dans le builder', function () {
    pbaSave($this, [pbaAccordeon([pbaItem('Q1', [pbaTexte('A')]), pbaItem('Q2', [])])])->assertOk();

    $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', function (array $builder) {
            $block = $builder['blocks'][0];

            expect($block['type'])->toBe('accordeon')
                ->and($block['locked'])->toBeFalse()
                ->and(array_column($block['children'], 'type'))->toBe(['accordeon_item', 'accordeon_item'])
                ->and(array_column($block['children'], 'slot_index'))->toBe([0, 1])
                ->and($block['children'][0]['data'])->toBe(['title' => 'Q1'])
                ->and($block['children'][0]['children'])->toHaveCount(1)
                ->and($block['children'][0]['children'][0]['data']['content'])->toBe('A')
                ->and($block['children'][1]['children'])->toBe([]);

            return true;
        });
});
