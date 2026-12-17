<?php

use App\Models\Article;
use App\Models\Media;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/** Article avec une image de galerie utilisee par lui seul : [article, chemin du fichier]. */
function bulkArticleWithMedia(): array
{
    $article = Article::factory()->create();
    $path = 'articles/gallery/'.$article->id.'.jpg';
    Storage::disk('public')->put($path, 'x');
    $media = Media::create(['path' => $path, 'original_name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1]);
    $article->media()->attach($media->id, ['order' => 0]);

    return [$article, $path];
}

it('protege la suppression en groupe par le code', function () {
    expect(Route::getRoutes()->getByName('admin.articles.bulk-destroy')->gatherMiddleware())->toContain('confirm.delete');
});

it('refuse la suppression en groupe sans code ou avec un mauvais code a Publication', function (array $extra) {
    setDeleteCode('4242');
    $articles = Article::factory()->count(2)->create();

    $this->actingAs(publicationUser())
        ->delete(route('admin.articles.bulk-destroy'), ['ids' => $articles->pluck('id')->all()] + $extra)
        ->assertRedirect()
        ->assertSessionHasErrors('delete_code');

    expect(Article::count())->toBe(2);
})->with([
    'sans code' => [[]],
    'mauvais code' => [['delete_code' => '0000']],
]);

it('supprime seulement les articles coches avec le bon code', function () {
    setDeleteCode('4242');
    [$first, $second, $kept] = Article::factory()->count(3)->create();

    $this->actingAs(publicationUser())
        ->delete(route('admin.articles.bulk-destroy'), ['ids' => [$first->id, $second->id], 'delete_code' => '4242'])
        ->assertRedirect(route('admin.articles.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', '2 articles supprimés.');

    expect(Article::pluck('id')->all())->toBe([$kept->id]);
});

it('accorde le singulier pour un seul article', function () {
    $article = Article::factory()->create();

    $this->actingAs(adminUser())
        ->delete(route('admin.articles.bulk-destroy'), ['ids' => [$article->id]])
        ->assertSessionHas('success', '1 article supprimé.');
});

it('demande le code au Super Admin une seule fois par session', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    [$first, $second] = Article::factory()->count(2)->create();

    $this->actingAs($admin)->delete(route('admin.articles.bulk-destroy'), ['ids' => [$first->id]])
        ->assertSessionHasErrors('delete_code');
    $this->actingAs($admin)->delete(route('admin.articles.bulk-destroy'), ['ids' => [$first->id], 'delete_code' => '4242'])
        ->assertSessionHasNoErrors();
    $this->actingAs($admin)->delete(route('admin.articles.bulk-destroy'), ['ids' => [$second->id]])
        ->assertSessionHasNoErrors();

    expect(Article::count())->toBe(0);
});

it('refuse une selection invalide', function (array $payload, string $key) {
    Article::factory()->create();

    $this->actingAs(adminUser())
        ->delete(route('admin.articles.bulk-destroy'), $payload)
        ->assertSessionHasErrors($key);

    expect(Article::count())->toBe(1);
})->with([
    'aucun article' => [[], 'ids'],
    'liste vide' => [['ids' => []], 'ids'],
    'pas une liste' => [['ids' => 'abc'], 'ids'],
    'article inconnu' => [['ids' => [999999]], 'ids.0'],
    'trop d articles' => [['ids' => range(1, 51)], 'ids'],
]);

it('supprime les fichiers des articles apres validation', function () {
    Storage::fake('public');
    [$first, $firstPath] = bulkArticleWithMedia();
    [$second, $secondPath] = bulkArticleWithMedia();

    $this->actingAs(adminUser())
        ->delete(route('admin.articles.bulk-destroy'), ['ids' => [$first->id, $second->id]])
        ->assertSessionHasNoErrors();

    expect(Article::count())->toBe(0)->and(Media::count())->toBe(0);
    Storage::disk('public')->assertMissing([$firstPath, $secondPath]);
});

it('ne retire aucun article ni fichier si une suppression echoue', function () {
    Storage::fake('public');
    [$first, $firstPath] = bulkArticleWithMedia();
    [$second] = bulkArticleWithMedia();
    Article::deleting(fn (Article $article) => $article->is($second) ? throw new RuntimeException('echec voulu') : null);

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs(adminUser())
        ->delete(route('admin.articles.bulk-destroy'), ['ids' => [$first->id, $second->id]]))
        ->toThrow(RuntimeException::class);

    expect(Article::count())->toBe(2)->and(Media::count())->toBe(2);
    Storage::disk('public')->assertExists($firstPath);
});
