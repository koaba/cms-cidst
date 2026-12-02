<?php

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\User;
use App\Services\PageBuilder\BlockFieldCatalog;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Super Admin']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    $this->page = Page::factory()->create();
});

function sfSave($test, Page $page, array $blocks)
{
    return $test->actingAs($test->admin)->postJson(route('admin.pages.builder.save', $page), ['blocks' => $blocks]);
}

it('propose section_fond dans la palette du builder', function () {
    expect(BlockFieldCatalog::for('section_fond')['creatable'])->toBeTrue();

    $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', fn (array $builder) => $builder['types']['section_fond']['label'] === 'Section à fond coloré');
});

it('cree puis relit un bloc section_fond avec les memes cles que l editeur classique', function () {
    sfSave($this, $this->page, [[
        'type' => 'section_fond',
        'data' => [
            'title' => 'Rejoignez-nous', 'text' => 'Contenu', 'bg_color' => 'blue',
            'button_label' => 'Contact', 'button_url' => '/contact', 'button_new_tab' => true,
        ],
    ]])->assertOk();

    $block = PageBlock::where('type', 'section_fond')->firstOrFail();

    expect($block->data)->toMatchArray([
        'title' => 'Rejoignez-nous', 'text' => 'Contenu', 'bg_color' => 'blue',
        'button_label' => 'Contact', 'button_url' => '/contact', 'button_new_tab' => true,
    ]);

    $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', fn (array $builder) => $builder['blocks'][0]['locked'] === false
            && $builder['blocks'][0]['data']['bg_color'] === 'blue');
});

it('rejette section_fond sans texte, couleur inconnue ou lien dangereux', function (array $data, string $field) {
    sfSave($this, $this->page, [['type' => 'section_fond', 'data' => $data]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(["blocks.0.data.$field"]);

    expect(PageBlock::where('type', 'section_fond')->exists())->toBeFalse();
})->with([
    'sans texte' => [['title' => 'Titre seul'], 'text'],
    'couleur inconnue' => [['text' => 'Contenu', 'bg_color' => 'rouge'], 'bg_color'],
    'lien javascript' => [['text' => 'Contenu', 'button_url' => 'javascript:alert(1)'], 'button_url'],
]);

it('modifie un bloc section_fond existant sans toucher a ses voisins', function () {
    $block = $this->page->blocks()->create(['type' => 'section_fond', 'order' => 0, 'data' => ['text' => 'Avant', 'bg_color' => 'gray']]);

    sfSave($this, $this->page, [
        ['id' => $block->id, 'type' => 'section_fond', 'data' => ['text' => 'Apres', 'bg_color' => 'dark']],
    ])->assertOk();

    expect($block->fresh()->data)->toMatchArray(['text' => 'Apres', 'bg_color' => 'dark']);
});
