<?php

use App\Models\Page;
use App\Models\PageBlock;

dataset('suppressions de blocs', [
    'bloc de premier niveau',
]);

beforeEach(function () {
    // Cree la cible comme Super Admin (memes appels que les tests existants du builder),
    // puis renvoie la route de suppression, la page qui porte le bouton et l'id du bloc.
    $this->makeTarget = function (string $kind): array {
        $page = Page::factory()->create();
        $admin = adminUser();
        $post = fn (string $route, array $params, array $data) => $this->actingAs($admin)->post(route($route, $params), $data);

        $post('admin.pages.blocks.store', [$page], ['type' => 'texte', 'content' => 'A']);
        $block = $page->blocks()->whereNull('parent_id')->first();

        return [
            'destroy' => ['admin.pages.blocks.destroy', [$page, $block->id]],
            'view' => ['admin.pages.blocks.index', [$page]],
            'id' => $block->id,
        ];
    };
});

it('refuse la suppression sans code a Publication', function (string $kind) {
    setDeleteCode('4242');
    $target = ($this->makeTarget)($kind);

    $this->actingAs(publicationUser())->delete(route(...$target['destroy']))
        ->assertRedirect()
        ->assertSessionHasErrors('delete_code');

    expect(PageBlock::find($target['id']))->not->toBeNull();
})->with('suppressions de blocs');

it('refuse la suppression avec un mauvais code a Publication', function (string $kind) {
    setDeleteCode('4242');
    $target = ($this->makeTarget)($kind);

    $this->actingAs(publicationUser())->delete(route(...$target['destroy']), ['delete_code' => '0000'])
        ->assertRedirect()
        ->assertSessionHasErrors('delete_code');

    expect(PageBlock::find($target['id']))->not->toBeNull();
})->with('suppressions de blocs');

it('supprime avec le bon code pour Publication', function (string $kind) {
    setDeleteCode('4242');
    $target = ($this->makeTarget)($kind);

    $this->actingAs(publicationUser())->delete(route(...$target['destroy']), ['delete_code' => '4242'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(PageBlock::find($target['id']))->toBeNull();
})->with('suppressions de blocs');

it('exempte le Super Admin du code', function (string $kind) {
    setDeleteCode('4242');
    $target = ($this->makeTarget)($kind);

    $this->actingAs(adminUser())->delete(route(...$target['destroy']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(PageBlock::find($target['id']))->toBeNull();
})->with('suppressions de blocs');

it('ajoute le champ code a la page du bouton pour Publication seulement', function (string $kind) {
    $target = ($this->makeTarget)($kind);

    $this->actingAs(publicationUser())->get(route(...$target['view']))
        ->assertOk()
        ->assertSee('name="delete_code"', false);

    $this->actingAs(adminUser())->get(route(...$target['view']))
        ->assertOk()
        ->assertDontSee('name="delete_code"', false);
})->with('suppressions de blocs');
