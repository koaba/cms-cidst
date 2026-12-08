<?php

use App\Blocks\BlockRegistry;
use App\Blocks\Design\DesignOptions;
use App\Models\Page;
use App\Models\User;
use App\Services\PageBuilder\BlockFieldCatalog;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

/** Toutes les paires [option, valeur] du catalogue, evaluees avant le demarrage de l'application. */
function bdoPairs(): array
{
    $pairs = [];

    foreach (DesignOptions::keys() as $key) {
        foreach (DesignOptions::values($key) as $value) {
            $pairs[] = [$key, $value];
        }
    }

    return $pairs;
}

function bdoRender(mixed $design): string
{
    return Blade::render('<x-block-design class="prose" :design="$design">x</x-block-design>', ['design' => $design]);
}

it('decrit les quatre options du bloc texte dans le catalogue', function () {
    $keys = array_column(BlockFieldCatalog::for('texte')['design']['fields'], 'key');

    expect($keys)->toBe(['align', 'width', 'padding', 'background']);
});

it('refuse une valeur hors liste pour chaque option', function (string $key) {
    $validator = Validator::make(
        ['content' => 'x', 'design' => [$key => 'inconnue']],
        BlockRegistry::rulesFor('texte')->rules(true)
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->keys())->toContain('design.'.$key);
})->with(['align', 'width', 'padding', 'background']);

it('accepte chaque valeur du catalogue', function (string $key, string $value) {
    $validator = Validator::make(
        ['content' => 'x', 'design' => [$key => $value]],
        BlockRegistry::rulesFor('texte')->rules(true)
    );

    expect($validator->passes())->toBeTrue()
        ->and($validator->validated()['design'][$key])->toBe($value);
})->with(fn () => bdoPairs());

it('rend une sortie differente pour chaque valeur du catalogue', function (string $key, string $value) {
    expect(bdoRender([$key => $value]))->not->toBe(bdoRender([]));
})->with(fn () => bdoPairs());

it('garde le rendu historique sans design', function () {
    expect(bdoRender([]))->toContain('class="prose max-w-none"');
});

it('rend les classes de chaque option choisie', function (string $key, string $value, string $class) {
    expect(bdoRender([$key => $value]))->toContain($class);
})->with([
    ['width', 'narrow', 'prose max-w-2xl mx-auto'],
    ['width', 'medium', 'prose max-w-4xl mx-auto'],
    ['padding', 'sm', 'py-2'],
    ['padding', 'md', 'py-6'],
    ['padding', 'lg', 'py-12'],
    ['background', 'surface', 'bg-cidst-surface'],
    ['background', 'soft', 'bg-cidst-primary/10'],
    ['background', 'primary', 'bg-cidst-primary text-cidst-primary-content'],
]);

it('ajoute un espacement vertical par defaut seulement quand un fond est choisi', function () {
    expect(bdoRender(['background' => 'soft']))->toContain('py-4')
        ->and(bdoRender(['background' => 'soft', 'padding' => 'lg']))->toContain('py-12')->not->toContain('py-4')
        ->and(bdoRender(['align' => 'center']))->not->toContain('py-');
});

it('ignore un design mal forme sans lever d exception', function (mixed $design) {
    expect(bdoRender($design))->toBe(bdoRender([]));
})->with([
    'texte' => ['oops'],
    'valeur tableau' => [['width' => ['x']]],
    'valeur inconnue' => [['padding' => 'enorme']],
]);

it('applique toutes les options au bloc texte de la page publique', function () {
    $page = Page::factory()->create();
    $page->blocks()->create([
        'type' => 'texte',
        'data' => ['content' => 'bonjour', 'design' => [
            'width' => 'narrow', 'align' => 'center', 'padding' => 'md', 'background' => 'soft',
        ]],
        'order' => 0,
    ]);

    $this->get(route('pages.show', $page))
        ->assertOk()
        ->assertSee('class="prose max-w-2xl mx-auto text-center py-6 bg-cidst-primary/10 rounded-lg px-6"', false);
});

it('enregistre les quatre options par la sauvegarde du builder', function () {
    $page = Page::factory()->create();
    $admin = User::factory()->create();
    Role::firstOrCreate(['name' => 'Super Admin']);
    $admin->assignRole('Super Admin');
    $design = ['align' => 'right', 'width' => 'medium', 'padding' => 'lg', 'background' => 'primary'];

    $this->actingAs($admin)
        ->postJson(route('admin.pages.builder.save', $page), [
            'blocks' => [['type' => 'texte', 'data' => ['content' => 'x', 'design' => $design]]],
        ])->assertOk();

    expect($page->blocks()->first()->data['design'])->toBe($design);
});
