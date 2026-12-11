<?php

use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->page = Page::factory()->create();
});

function plbBloc(Page $page, string $type, array $data, int $order, array $extra = [])
{
    return $page->blocks()->create(['type' => $type, 'data' => $data, 'order' => $order] + $extra);
}

it('ne propose aucun lien vers l editeur classique dans le Builder', function () {
    plbBloc($this->page, 'type_futur', ['x' => 1], 0);

    $this->actingAs(adminUser())
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertOk()
        ->assertDontSee('Éditeur classique', false)
        ->assertDontSee('éditeur classique', false);
});

it('explique qu un bloc de type inconnu peut etre deplace ou supprime', function () {
    plbBloc($this->page, 'type_futur', ['x' => 1], 0);

    $this->actingAs(adminUser())
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertSee('n\'est pas connu du Page Builder', false);
});

it('supprime un bloc de type inconnu et ses enfants quand il est retire du Builder', function () {
    $texte = plbBloc($this->page, 'texte', ['content' => 'A'], 0);
    $inconnu = plbBloc($this->page, 'type_futur', ['column_count' => 2], 1);
    $enfant = plbBloc($this->page, 'texte', ['content' => 'Enfant'], 0, ['parent_id' => $inconnu->id, 'slot_index' => 0]);

    $this->actingAs(adminUser())
        ->postJson(route('admin.pages.builder.save', $this->page), [
            'blocks' => [['id' => $texte->id, 'type' => 'texte', 'data' => ['content' => 'A']]],
        ])->assertOk();

    $this->assertDatabaseMissing('page_blocks', ['id' => $inconnu->id]);
    $this->assertDatabaseMissing('page_blocks', ['id' => $enfant->id]);
    $this->assertDatabaseHas('page_blocks', ['id' => $texte->id]);
});
