<?php

use App\Models\Article;
use App\Models\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function dropOgMigration(): object
{
    return require database_path('migrations/2026_12_30_100000_drop_og_image_from_seo_metas_table.php');
}

function seoRow(array $attributes): void
{
    DB::table('seo_metas')->insert(['seoable_type' => Article::class, 'seoable_id' => Article::factory()->create()->id] + $attributes);
}

it('a supprime la colonne og_image', function () {
    expect(Schema::hasColumn('seo_metas', 'og_image'))->toBeFalse();
});

it('restaure les chemins au retour puis supprime a nouveau', function () {
    $media = Media::factory()->create(['path' => 'seo/partage.jpg']);
    seoRow(['og_media_id' => $media->id]);

    dropOgMigration()->down();
    expect(DB::table('seo_metas')->value('og_image'))->toBe('seo/partage.jpg');

    dropOgMigration()->up();
    expect(Schema::hasColumn('seo_metas', 'og_image'))->toBeFalse()
        ->and(DB::table('seo_metas')->value('og_media_id'))->toBe($media->id);
})->skip(fn () => DB::connection()->getDriverName() !== 'sqlite', 'DDL hors transaction sur MySQL');

it('refuse de supprimer la colonne si une image n est pas rattachee', function () {
    dropOgMigration()->down();
    seoRow(['og_image' => 'seo/orpheline.jpg']);

    expect(fn () => dropOgMigration()->up())->toThrow(RuntimeException::class, 'seo/orpheline.jpg')
        ->and(Schema::hasColumn('seo_metas', 'og_image'))->toBeTrue();
})->skip(fn () => DB::connection()->getDriverName() !== 'sqlite', 'DDL hors transaction sur MySQL');
