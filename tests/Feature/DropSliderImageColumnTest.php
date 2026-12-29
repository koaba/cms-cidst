<?php

use App\Models\Media;
use App\Models\Slider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

beforeEach(fn () => Queue::fake());

// Hors SQLite, un changement de schema valide la transaction du test et pollue la base.
$horsSqlite = fn () => DB::getDriverName() !== 'sqlite';

/** Migration remise dans l'etat d'avant : la colonne image existe et contient $path. */
function migrationAvecCheminSlider(Slider $slider, string $path): object
{
    $migration = require database_path('migrations/2026_12_31_200000_drop_image_from_sliders_table.php');
    $migration->down();
    DB::table('sliders')->where('id', $slider->id)->update(['image' => $path]);

    return $migration;
}

it('ne garde plus de chemin d image sur les sliders', function () {
    expect(Schema::hasColumn('sliders', 'image'))->toBeFalse();
});

it('refuse de supprimer la colonne s il reste un slider non rattache', function () {
    $slider = Slider::factory()->create();
    $migration = migrationAvecCheminSlider($slider, 'sliders/seul.jpg');

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'sliders/seul.jpg')
        ->and(Schema::hasColumn('sliders', 'image'))->toBeTrue();
})->skip($horsSqlite, 'Test de schema reserve a SQLite');

it('reconstitue les chemins au retour arriere', function () {
    $slider = Slider::factory()->create();
    $slider->media()->attach(Media::factory()->create(['path' => 'sliders/a.jpg']), ['order' => 0]);
    $migration = migrationAvecCheminSlider($slider, 'sliders/a.jpg');

    $migration->up();
    expect(Schema::hasColumn('sliders', 'image'))->toBeFalse();

    $migration->down();
    expect(DB::table('sliders')->value('image'))->toBe('sliders/a.jpg');
})->skip($horsSqlite, 'Test de schema reserve a SQLite');
