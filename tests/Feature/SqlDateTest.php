<?php

use App\Models\Article;
use App\Models\PageView;
use App\Support\SqlDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Expression attendue pour le pilote teste (SQLite en local, MySQL en CI). */
function expressionRegroupement(string $colonne, string $format = '%Y-%m'): string
{
    $colonne = DB::getQueryGrammar()->wrap($colonne);

    return DB::connection()->getDriverName() === 'sqlite'
        ? "strftime('{$format}', {$colonne})"
        : "DATE_FORMAT({$colonne}, '{$format}')";
}

it('produit l expression de regroupement du pilote', function () {
    expect(SqlDate::bucket('viewed_at', 'Y-m'))->toBe(expressionRegroupement('viewed_at'))
        ->and(SqlDate::bucket('viewed_at', 'Y-m-d'))->toBe(expressionRegroupement('viewed_at', '%Y-%m-%d'));
});

it('echappe le nom de colonne selon la grammaire', function () {
    expect(SqlDate::bucket('page_views.viewed_at', 'Y-m'))->toBe(expressionRegroupement('page_views.viewed_at'));
});

it('refuse un format non gere', function () {
    SqlDate::bucket('viewed_at', 'd/m/Y');
})->throws(InvalidArgumentException::class, 'Format de date non gere : d/m/Y');

it('regroupe reellement les lignes par mois et par jour', function () {
    $article = Article::factory()->create();

    foreach (['2026-01-05 10:00:00', '2026-01-05 18:00:00', '2026-01-20 09:00:00', '2026-02-01 08:00:00'] as $i => $at) {
        PageView::create([
            'viewable_type' => Article::class,
            'viewable_id' => $article->id,
            'ip_hash' => "h{$i}",
            'viewed_at' => $at,
        ]);
    }

    $byMonth = PageView::query()
        ->selectRaw(SqlDate::bucket('viewed_at', 'Y-m').' as bucket, count(*) as total')
        ->groupBy('bucket')->orderBy('bucket')
        ->pluck('total', 'bucket')->all();

    $byDay = PageView::query()
        ->selectRaw(SqlDate::bucket('viewed_at', 'Y-m-d').' as bucket, count(*) as total')
        ->groupBy('bucket')->orderBy('bucket')
        ->pluck('total', 'bucket')->all();

    expect($byMonth)->toBe(['2026-01' => 3, '2026-02' => 1])
        ->and($byDay)->toBe(['2026-01-05' => 2, '2026-01-20' => 1, '2026-02-01' => 1]);
});
