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

it('explique qu un bloc de type inconnu est conserve et seulement deplacable', function () {
    plbBloc($this->page, 'type_futur', ['x' => 1], 0);

    $this->actingAs(adminUser())
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertSee('n\'est pas connu du Page Builder', false);
});
