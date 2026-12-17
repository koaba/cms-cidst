<?php

use App\Models\Article;
use App\Models\Page;

it('ajoute le champ code aux suppressions pour Publication', function () {
    Article::factory()->create();
    Page::factory()->create();
    $user = publicationUser();
    foreach (['admin.articles.index', 'admin.pages.index'] as $r) {
        $this->actingAs($user)->get(route($r))->assertOk()->assertSee('name="delete_code"', false);
    }
});

it('ne demande pas le code au Super Admin', function () {
    Article::factory()->create();
    $this->actingAs(adminUser())->get(route('admin.articles.index'))->assertOk()->assertDontSee('name="delete_code"', false);
});

it('propose le champ code dans les reglages', function () {
    $this->actingAs(adminUser())->get(route('admin.settings.edit'))->assertOk()->assertSee('name="new_delete_code"', false);
});

it('rend les suppressions des listes par le composant delete-form', function (string $route, string $factory, string $message) {
    $factory::factory()->create();

    $this->actingAs(publicationUser())->get(route($route))->assertOk()
        ->assertSee($message, false)
        ->assertSee('data-delete-form', false)
        ->assertSee('onsubmit="return false"', false)
        ->assertDontSee('prompt(', false)
        ->assertDontSee('confirm(', false);
})->with([
    'articles' => ['admin.articles.index', Article::class, 'Supprimer cet article ?'],
    'pages' => ['admin.pages.index', Page::class, 'Supprimer cette page ?'],
]);

it('propose une seule fenetre de suppression avec un code masque', function () {
    Article::factory()->count(2)->create();

    $html = $this->actingAs(publicationUser())->get(route('admin.articles.index'))->assertOk()->getContent();

    expect(substr_count($html, 'id="delete-dialog"'))->toBe(1)
        ->and($html)->toMatch('/<input[^>]*id="delete-dialog-code"[^>]*type="password"/');
});
