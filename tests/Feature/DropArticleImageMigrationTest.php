<?php

use App\Models\Article;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

/** Migration remise dans l'etat d'avant : la colonne image existe et contient $path. */
function migrationAvecAncienneImage(Article $article, string $path): object
{
    $migration = require database_path('migrations/2026_12_28_180000_drop_image_from_articles_table.php');
    $migration->down();
    DB::table('articles')->where('id', $article->id)->update(['image' => $path]);

    return $migration;
}

// Hors SQLite, un changement de schema valide la transaction du test et pollue la base.
$horsSqlite = fn () => DB::getDriverName() !== 'sqlite';

it('rattache l ancienne image a la mediatheque avant de supprimer la colonne', function () {
    UploadedFile::fake()->image('a.jpg', 800, 400)->storeAs('articles', 'a.jpg', 'public');
    $article = Article::factory()->create();

    migrationAvecAncienneImage($article, 'articles/a.jpg')->up();

    $cover = $article->fresh()->coverMedia;

    expect(Schema::hasColumn('articles', 'image'))->toBeFalse()
        ->and($cover->path)->toBe('articles/a.jpg')
        ->and($cover->width)->toBe(800);
})->skip($horsSqlite, 'Test de schema reserve a SQLite');

it('ne supprime rien quand un fichier est introuvable', function () {
    $article = Article::factory()->create();
    $migration = migrationAvecAncienneImage($article, 'articles/absent.jpg');

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'articles/absent.jpg')
        ->and(Schema::hasColumn('articles', 'image'))->toBeTrue();
})->skip($horsSqlite, 'Test de schema reserve a SQLite');
