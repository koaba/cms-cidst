<?php

use App\Models\Article;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

const PROTECTION_LEVELS = ['suppression', 'toujours', 'changement-code'];

/** Niveau de protection declare sur la route par le middleware confirm.delete (null = aucun). */
function protectionLevelOf(LaravelRoute $route): ?string
{
    foreach ($route->gatherMiddleware() as $middleware) {
        $level = match ($middleware) {
            'confirm.delete' => 'suppression',
            'confirm.delete:always' => 'toujours',
            'confirm.delete:code-change' => 'changement-code',
            default => null,
        };

        if ($level !== null) {
            return $level;
        }
    }

    return null;
}

/** Noms des routes d'administration qui modifient des donnees (tout sauf GET et HEAD). */
function protectionWritingAdminRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $route) => str_starts_with($route->uri(), 'admin')
            && array_diff($route->methods(), ['GET', 'HEAD']) !== [])
        ->map(fn (LaravelRoute $route) => $route->getName() ?? '(sans nom) '.$route->uri())
        ->values()
        ->all();
}

it('declare seulement des niveaux valides', function () {
    expect(config('protection.routes'))->toBeArray()->not->toBeEmpty()
        ->and(array_diff(array_values(config('protection.routes')), PROTECTION_LEVELS))->toBe([]);
});

it('porte sur chaque route configuree le middleware du niveau indique', function () {
    $mismatches = [];

    foreach (config('protection.routes') as $name => $level) {
        $route = Route::getRoutes()->getByName($name);
        $actual = $route ? protectionLevelOf($route) : 'route absente';

        if ($actual !== $level) {
            $mismatches[$name] = "config : {$level}, route : {$actual}";
        }
    }

    expect($mismatches)->toBe([]);
});

it('ne laisse aucune route protegee en dehors de la config', function () {
    $outside = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $route) => protectionLevelOf($route) !== null)
        ->map(fn (LaravelRoute $route) => $route->getName() ?? $route->uri())
        ->reject(fn (string $name) => array_key_exists($name, config('protection.routes')))
        ->values()
        ->all();

    expect($outside)->toBe([]);
});

it('classe chaque route admin qui modifie des donnees : protegee ou libre avec une raison', function () {
    $classified = array_merge(array_keys(config('protection.routes')), array_keys(config('protection.libres')));

    expect(array_values(array_diff(protectionWritingAdminRoutes(), $classified)))->toBe([]);
});

it('garde les routes libres sans code, existantes et justifiees', function () {
    $problems = [];

    foreach (config('protection.libres') as $name => $reason) {
        $route = Route::getRoutes()->getByName($name);

        if (! $route) {
            $problems[$name] = 'route absente';
        } elseif (protectionLevelOf($route) !== null) {
            $problems[$name] = 'protegee : la retirer de libres';
        } elseif (! is_string($reason) || trim($reason) === '') {
            $problems[$name] = 'raison manquante';
        }
    }

    expect($problems)->toBe([]);
});

it('documente les routes dont le code est verifie dans le controleur', function () {
    expect(config('protection.manuelles'))->toBeArray()->not->toBeEmpty();

    foreach (config('protection.manuelles') as $name => $reason) {
        expect(Route::getRoutes()->getByName($name))->not->toBeNull()
            ->and($reason)->toBeString()->not->toBeEmpty();
    }
});

it('ne classe aucune route DELETE admin comme libre', function () {
    $deletes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $route) => str_starts_with($route->uri(), 'admin') && in_array('DELETE', $route->methods(), true))
        ->map(fn (LaravelRoute $route) => $route->getName())
        ->all();

    expect(array_values(array_intersect($deletes, array_keys(config('protection.libres')))))->toBe([]);
});

it('lit le niveau dans la config quand la route n en declare pas', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    [$first, $second] = Article::factory()->count(2)->create();

    // Une fois le code confirme dans la session, le niveau "suppression" ne le redemande plus...
    $this->actingAs($admin)->delete(route('admin.articles.destroy', $first), ['delete_code' => '4242'])->assertSessionHasNoErrors();

    // ... mais le niveau "toujours", lu dans la config, le redemande.
    config(['protection.routes' => ['admin.articles.destroy' => 'toujours'] + config('protection.routes')]);
    $this->actingAs($admin)->delete(route('admin.articles.destroy', $second))->assertSessionHasErrors('delete_code');

    expect(Article::find($second->id))->not->toBeNull();
});
