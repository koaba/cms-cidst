<?php

use App\Models\Article;
use App\Services\DeleteCodeVerifier;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

const PROTECTION_LEVELS = ['suppression', 'toujours', 'changement-code'];

/** Middlewares confirm.delete de la route (avec ou sans parametre). */
function protectionMiddlewaresOf(LaravelRoute $route): array
{
    return array_values(array_filter(
        $route->gatherMiddleware(),
        fn ($middleware) => is_string($middleware) && ($middleware === 'confirm.delete' || str_starts_with($middleware, 'confirm.delete:')),
    ));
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

it('met le middleware confirm.delete, sans parametre, sur chaque route configuree', function () {
    $problems = [];

    foreach (array_keys(config('protection.routes')) as $name) {
        $route = Route::getRoutes()->getByName($name);
        $found = $route ? protectionMiddlewaresOf($route) : ['route absente'];

        if ($found !== ['confirm.delete']) {
            $problems[$name] = implode(', ', $found) ?: 'aucun middleware';
        }
    }

    expect($problems)->toBe([]);
});

it('ne laisse aucune route protegee en dehors de la config', function () {
    $outside = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $route) => protectionMiddlewaresOf($route) !== [])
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
        } elseif (protectionMiddlewaresOf($route) !== []) {
            $problems[$name] = 'protegee : la retirer de libres';
        } elseif (! is_string($reason) || trim($reason) === '') {
            $problems[$name] = 'raison manquante';
        }
    }

    expect($problems)->toBe([]);
});

it('documente les routes dont le code est verifie dans le controleur', function () {
    expect(config('protection.manuelles'))->toBeArray()->not->toBeEmpty();

    foreach (config('protection.manuelles') as $name => $entry) {
        expect(Route::getRoutes()->getByName($name))->not->toBeNull()
            ->and($entry['niveau'])->toBeIn([null, 'toujours'])
            ->and($entry['raison'])->toBeString()->not->toBeEmpty();
    }
});

it('ne classe aucune route DELETE admin comme libre', function () {
    $deletes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $route) => str_starts_with($route->uri(), 'admin') && in_array('DELETE', $route->methods(), true))
        ->map(fn (LaravelRoute $route) => $route->getName())
        ->all();

    expect(array_values(array_intersect($deletes, array_keys(config('protection.libres')))))->toBe([]);
});

it('donne le niveau depuis la config, avec "suppression" par defaut', function () {
    $codes = app(DeleteCodeVerifier::class);

    expect($codes->levelFor('admin.users.store'))->toBe('toujours')
        ->and($codes->levelFor('admin.settings.update'))->toBe('changement-code')
        ->and($codes->levelFor('profile.update'))->toBe('toujours')
        ->and($codes->levelFor('admin.articles.destroy'))->toBe('suppression')
        ->and($codes->levelFor('route.inconnue'))->toBe('suppression')
        ->and($codes->levelFor(null))->toBe('suppression');
});

it('lit le niveau dans la config pour le middleware', function () {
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

it('declare dans chaque <x-code-guard> une route connue de la config', function () {
    $known = array_merge(
        array_keys(config('protection.routes')),
        array_keys(array_filter(config('protection.manuelles'), fn (array $entry) => $entry['niveau'] !== null)),
    );
    $guards = 0;
    $unknown = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        preg_match_all('/<x-code-guard\b[^>]*>/s', $file->getContents(), $tags);

        foreach ($tags[0] as $tag) {
            $guards++;
            preg_match('/\sroute="([^"]+)"/', $tag, $route);

            if (! isset($route[1]) || ! in_array($route[1], $known, true)) {
                $unknown[] = $file->getRelativePathname().' : '.($route[1] ?? 'route manquante');
            }
        }
    }

    expect($guards)->toBeGreaterThan(0)->and($unknown)->toBe([]);
});
