<?php

use App\Models\Article;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('conserve les retours a la ligne du contenu d un article', function () {
    $article = Article::factory()->create(['content' => "Premier paragraphe.\n\nSecond paragraphe."]);

    $this->get(route('blog.show', $article))
        ->assertOk()
        ->assertSee("Premier paragraphe.<br />\n<br />\nSecond paragraphe.", false);
});

it('echappe toujours le HTML saisi dans un article', function () {
    $article = Article::factory()->create(['content' => '<script>alert(1)</script>']);

    $this->get(route('blog.show', $article))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});
