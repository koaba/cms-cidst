<?php

use App\Models\Page;
use App\Services\PageBuilder\BlockApplier;
use App\Services\PageBuilder\BlockPlanner;
use App\Services\PageBuilder\BlockSyncService;
use Illuminate\Validation\ValidationException;

/*
 * Decoupe de BlockSyncService (lot S1) : la validation et le plan sont dans BlockPlanner,
 * l'ecriture, l'arbre sauvegarde et l'empreinte dans BlockApplier. BlockSyncService garde
 * l'API publique (sync, version, constantes, listes de types) et orchestre la transaction.
 */

beforeEach(function () {
    $this->page = Page::factory()->create();
    $this->texte = $this->page->blocks()->create(['type' => 'texte', 'data' => ['content' => 'Texte initial'], 'order' => 0]);
    $this->bouton = $this->page->blocks()->create(['type' => 'bouton', 'data' => ['label' => 'Bouton initial', 'url' => '/a'], 'order' => 1]);
});

function bspRoots(Page $page)
{
    return $page->blocks()->whereNull('parent_id')->orderBy('order')->get()->keyBy('id');
}

it('place le plan dans BlockPlanner et l ecriture dans BlockApplier', function () {
    expect(class_exists(BlockPlanner::class))->toBeTrue()
        ->and(class_exists(BlockApplier::class))->toBeTrue();
});

it('fait orchestrer BlockSyncService par un BlockPlanner et un BlockApplier', function () {
    $types = array_map(
        fn (ReflectionParameter $parameter) => $parameter->getType()->getName(),
        (new ReflectionClass(BlockSyncService::class))->getConstructor()->getParameters(),
    );

    expect($types)->toBe([BlockPlanner::class, BlockApplier::class]);
});

it('garde BlockSyncService court', function () {
    expect(count(file(app_path('Services/PageBuilder/BlockSyncService.php'))))->toBeLessThan(250);
});

it('garde l API publique de BlockSyncService', function () {
    expect(BlockSyncService::ITEM_TYPE)->toBe('accordeon_item')
        ->and(BlockSyncService::MAX_GALLERY_ITEMS)->toBe(20)
        ->and(BlockSyncService::mediaKind('video'))->toBe('video')
        ->and(BlockSyncService::mediaKind('image'))->toBe('image');
});

it('prepare un plan sans rien ecrire', function () {
    $plan = app(BlockPlanner::class)->plan([
        ['id' => $this->bouton->id, 'type' => 'bouton', 'data' => ['label' => 'Modifie', 'url' => '/b']],
        ['type' => 'texte', 'data' => ['content' => 'Nouveau']],
    ], bspRoots($this->page));

    expect($plan)->toHaveCount(2)
        ->and($plan[0]['block']->id)->toBe($this->bouton->id)
        ->and($plan[0]['data']['label'])->toBe('Modifie')
        ->and($plan[1]['block'])->toBeNull()
        ->and($plan[1]['type'])->toBe('texte')
        ->and($this->page->blocks()->count())->toBe(2)
        ->and($this->bouton->fresh()->data['label'])->toBe('Bouton initial');
});

it('refuse de changer le type d un bloc existant', function () {
    $erreurs = [];

    try {
        app(BlockPlanner::class)->plan([
            ['id' => $this->bouton->id, 'type' => 'texte', 'data' => ['content' => 'x']],
        ], bspRoots($this->page));
    } catch (ValidationException $e) {
        $erreurs = $e->errors();
    }

    expect($erreurs)->toHaveKey('blocks.0.type');
});

it('refuse un id qui n est pas un bloc racine de la page', function () {
    $autre = Page::factory()->create()->blocks()->create(['type' => 'texte', 'data' => ['content' => 'Ailleurs'], 'order' => 0]);
    $erreurs = [];

    try {
        app(BlockPlanner::class)->assertIdsAreRootBlocksOfPage([
            ['id' => $autre->id, 'type' => 'texte'],
        ], bspRoots($this->page));
    } catch (ValidationException $e) {
        $erreurs = $e->errors();
    }

    expect($erreurs)->toHaveKey('blocks.0.id');
});

it('compte les blocs que le plan va supprimer', function () {
    $roots = bspRoots($this->page);
    $planner = app(BlockPlanner::class);
    $plan = $planner->plan([
        ['id' => $this->bouton->id, 'type' => 'bouton', 'data' => ['label' => 'Bouton', 'url' => '/b']],
    ], $roots);

    expect($planner->countDeletions($plan, $roots))->toBe(1);
});

it('ecrit le plan et relit l arbre sauvegarde', function () {
    $roots = bspRoots($this->page);
    $plan = app(BlockPlanner::class)->plan([
        ['id' => $this->bouton->id, 'type' => 'bouton', 'data' => ['label' => 'Modifie', 'url' => '/b']],
    ], $roots);

    $applier = app(BlockApplier::class);
    $applier->apply($this->page, $plan, $roots);

    expect(collect($applier->savedTree($this->page))->pluck('id')->all())->toBe([$this->bouton->id])
        ->and($this->bouton->fresh()->data['label'])->toBe('Modifie')
        ->and($this->bouton->fresh()->order)->toBe(0)
        ->and($this->texte->fresh())->toBeNull();
});

it('calcule la meme empreinte par BlockSyncService et par BlockApplier', function () {
    $avant = app(BlockApplier::class)->version($this->page);

    expect($avant)->toBe(app(BlockSyncService::class)->version($this->page));

    $this->bouton->update(['data' => ['label' => 'Autre', 'url' => '/a']]);

    expect(app(BlockApplier::class)->version($this->page))->not->toBe($avant);
});
