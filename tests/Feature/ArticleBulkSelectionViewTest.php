<?php

use App\Models\Article;

it('affiche les cases a cocher et le formulaire de suppression en groupe', function (string $role) {
    $article = Article::factory()->create();
    $user = $role === 'admin' ? adminUser() : publicationUser();

    $this->actingAs($user)->get(route('admin.articles.index'))
        ->assertOk()
        ->assertSee('action="'.route('admin.articles.bulk-destroy').'"', false)
        ->assertSee('id="bulk-delete-form"', false)
        ->assertSee('data-bulk-all', false)
        ->assertSee('data-bulk-submit', false)
        ->assertSee('name="ids[]" value="'.$article->id.'" form="bulk-delete-form" data-bulk-item', false);
})->with(['admin', 'publication']);

it('garde la suppression simple sur chaque ligne', function () {
    $article = Article::factory()->create();

    $this->actingAs(adminUser())->get(route('admin.articles.index'))
        ->assertSee('action="'.route('admin.articles.destroy', $article).'"', false);
});
