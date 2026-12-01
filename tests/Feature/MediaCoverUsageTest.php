<?php

use App\Jobs\ProcessMediaImage;
use App\Models\Article;
use App\Models\Media;
use App\Services\MediaOverviewService;
use Illuminate\Support\Facades\Bus;

beforeEach(fn () => Bus::fake([ProcessMediaImage::class]));

dataset('mcLiens', [
    'couverture' => [fn (Article $article, Media $media) => $article->coverMedia()->associate($media)->save()],
    'articles.image' => [fn (Article $article, Media $media) => $article->forceFill(['image' => $media->path])->save()],
    'Open Graph' => [fn (Article $article, Media $media) => $article->seo()->create(['og_image' => $media->path])],
]);

it('affiche dans la mediatheque l article qui utilise un media sans pivot', function (Closure $lier) {
    $article = Article::factory()->create(['title' => 'Article illustre']);
    $media = Media::factory()->create();
    $lier($article, $media);

    $this->actingAs(adminUser())->get(route('admin.media.index'))
        ->assertOk()
        ->assertSee('Article illustre')
        ->assertDontSee('Non utilis');
})->with('mcLiens');

it('ne compte pas ce media comme orphelin sur le tableau de bord', function (Closure $lier) {
    $media = Media::factory()->create();
    $lier(Article::factory()->create(), $media);
    Media::factory()->create();

    $overview = app(MediaOverviewService::class)->overview();

    expect($overview['alerts']['orphans'])->toBe(1)
        ->and(collect($overview['recent'])->sum('used'))->toBe(1);
})->with('mcLiens');

it('ne cite qu une fois un article qui utilise le media de deux facons', function () {
    $article = Article::factory()->create();
    $media = Media::factory()->create();
    $article->coverMedia()->associate($media)->save();
    $article->media()->attach($media->id, ['order' => 0]);

    expect($media->usages())->toHaveCount(1);
});
