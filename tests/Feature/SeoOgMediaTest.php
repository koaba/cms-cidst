<?php

use App\Models\Article;
use App\Models\Media;
use App\Models\Page;
use App\Models\SeoMeta;
use App\Services\ArticleDeleter;
use App\Services\MediaOverviewService;
use App\Services\SeoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Bus::fake();
    Storage::fake('public');
});

function ogMigration(): object
{
    return require database_path('migrations/2026_12_29_100000_add_og_media_id_to_seo_metas_table.php');
}

/** Revient au schema d'avant l'etape 3a : og_image presente, og_media_id absente. */
function ogSchemaAvant(): void
{
    (require database_path('migrations/2026_12_30_100000_drop_og_image_from_seo_metas_table.php'))->down();
    ogMigration()->down();
}

function ancienneLigne(string $chemin): SeoMeta
{
    $meta = Article::factory()->create()->seo()->make();
    $meta->forceFill(['og_image' => $chemin])->save();

    return $meta;
}

function ogImageMedia(array $attributes = []): Media
{
    return Media::factory()->create(['path' => 'seo/partage.jpg', 'mime_type' => 'image/jpeg'] + $attributes);
}

it('enregistre puis retire l image de partage d un article', function () {
    $article = Article::factory()->create();
    $media = ogImageMedia();
    $send = fn ($value) => $this->actingAs(adminUser())->put(route('admin.articles.update', $article), [
        'title' => 'Titre', 'content' => 'Contenu', 'seo' => ['og_media_id' => $value],
    ])->assertSessionHasNoErrors();

    $send($media->id);
    expect($article->fresh()->seo->og_media_id)->toBe($media->id);

    $send('');
    expect($article->fresh()->seo->og_media_id)->toBeNull();
});

it('enregistre l image de partage a la creation d une page', function () {
    $media = ogImageMedia();

    $this->actingAs(publicationUser())->post(route('admin.pages.store'), [
        'title' => 'Page partagee', 'content' => 'Contenu', 'published_at' => '2026-10-22T14:30',
        'seo' => ['og_media_id' => $media->id],
    ])->assertSessionHasNoErrors();

    expect(Page::where('title', 'Page partagee')->firstOrFail()->seo->og_media_id)->toBe($media->id);
});

it('refuse un media qui n est pas une image', function () {
    $pdf = Media::factory()->create(['path' => 'docs/a.pdf', 'mime_type' => 'application/pdf']);

    $this->actingAs(adminUser())->put(route('admin.articles.update', Article::factory()->create()), [
        'title' => 'Titre', 'content' => 'Contenu', 'seo' => ['og_media_id' => $pdf->id],
    ])->assertSessionHasErrors('seo.og_media_id');
});

it('affiche le selecteur et sa fenetre sur les formulaires', function (Closure $url) {
    $this->actingAs(adminUser())->get($url())->assertOk()
        ->assertSee('name="seo[og_media_id]"', false)
        ->assertSee('id="media-picker-modal"', false);
})->with([
    'article, creation' => [fn () => route('admin.articles.create')],
    'article, edition' => [fn () => route('admin.articles.edit', Article::factory()->create())],
    'page, creation' => [fn () => route('admin.pages.create')],
    'page, edition' => [fn () => route('admin.pages.edit', Page::factory()->create())],
]);

it('publie l image choisie dans les balises de partage', function () {
    $article = Article::factory()->create();
    $article->seo()->create(['og_media_id' => ogImageMedia()->id]);

    expect(SeoService::image($article->fresh()))->toBe(Storage::disk('public')->url('seo/partage.jpg'));
});

it('libere l image quand l article est supprime', function () {
    $article = Article::factory()->create();
    $media = ogImageMedia();
    $article->seo()->create(['og_media_id' => $media->id]);

    app(ArticleDeleter::class)->delete($article);

    expect(DB::table('seo_metas')->count())->toBe(0)
        ->and(app(MediaOverviewService::class)->isInUse($media))->toBeFalse();
});

it('rattache les anciens chemins a la mediatheque', function () {
    ogSchemaAvant();
    $known = ogImageMedia();
    Storage::disk('public')->put('seo/orpheline.jpg', 'x');
    $first = ancienneLigne('seo/partage.jpg');
    $second = ancienneLigne('seo/orpheline.jpg');

    ogMigration()->up();

    expect($first->fresh()->og_media_id)->toBe($known->id)
        ->and($second->fresh()->og_media_id)->toBe(Media::where('path', 'seo/orpheline.jpg')->value('id'))
        ->and($second->fresh()->og_media_id)->not->toBeNull();
})->skip(fn () => DB::connection()->getDriverName() !== 'sqlite', 'DDL hors transaction sur MySQL');

it('s arrete sans rien modifier si un fichier manque', function () {
    ogSchemaAvant();
    ancienneLigne('seo/absente.jpg');

    expect(fn () => ogMigration()->up())->toThrow(RuntimeException::class, 'seo/absente.jpg')
        ->and(Schema::hasColumn('seo_metas', 'og_media_id'))->toBeFalse();
})->skip(fn () => DB::connection()->getDriverName() !== 'sqlite', 'DDL hors transaction sur MySQL');

it('deplie le bloc SEO par un element natif, ouvert en cas d erreur', function () {
    $url = route('admin.articles.edit', Article::factory()->create());

    $this->actingAs(adminUser())->get($url)
        ->assertSee('<details class="collapse collapse-arrow bg-base-200 mt-6"', false)
        ->assertSee('<summary class="collapse-title font-medium">Référencement (SEO)</summary>', false)
        ->assertDontSee('mt-6" open', false);

    $this->from($url)->followingRedirects()
        ->put(str_replace('/edit', '', $url), ['title' => 'T', 'content' => 'C', 'seo' => ['canonical_url' => 'faux']])
        ->assertSee('mt-6" open', false);
});
