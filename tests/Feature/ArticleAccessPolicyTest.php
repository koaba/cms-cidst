<?php

use App\Models\Article;

it('laisse un role Publication ouvrir l article d un autre auteur (regle assumee)', function () {
    $article = Article::factory()->create();

    $this->actingAs(publicationUser())->get(route('admin.articles.edit', $article))->assertOk();
});
