<?php

use App\Blocks\BlockRegistry;
use App\Contracts\DeclaresMediaFields;
use App\Services\PageBuilder\BlockFieldCatalog;
use App\Services\PageBuilder\BlockSyncService;

it('decrit exactement les types editables', function () {
    expect(array_keys(BlockFieldCatalog::all()))->toEqualCanonicalizing(BlockSyncService::editableTypes());
});

it('a les memes cles de champs que les regles de validation (hors media et design)', function (string $type) {
    $rules = BlockRegistry::rulesFor($type);
    $media = $rules instanceof DeclaresMediaFields ? $rules->mediaFields() : [];

    // Un champ media (« images ») exclut aussi ses regles d'elements (« images.* »).
    $isMedia = fn (string $key) => collect($media)->contains(fn (string $field) => $key === $field || str_starts_with($key, $field.'.'));

    $ruleKeys = array_values(array_filter(
        array_keys($rules->rules(false)),
        fn (string $key) => ! $isMedia($key) && $key !== 'design' && ! str_starts_with($key, 'design.'),
    ));
    $fieldKeys = array_column(BlockFieldCatalog::for($type)['fields'], 'key');

    expect($fieldKeys)->toEqualCanonicalizing($ruleKeys);
})->with(fn () => BlockSyncService::editableTypes());

it('fournit une valeur par defaut pour chaque champ', function (string $type) {
    $definition = BlockFieldCatalog::for($type);

    expect(array_keys($definition['defaults']))
        ->toEqualCanonicalizing(array_column($definition['fields'], 'key'));
})->with(fn () => BlockSyncService::editableTypes());

it('refuse un type absent du catalogue', function () {
    BlockFieldCatalog::for('type_inexistant');
})->throws(InvalidArgumentException::class);

it('a pour chaque type du catalogue des regles enregistrees et une vue publique', function (string $type) {
    expect(BlockRegistry::types())->toContain($type)
        ->and(view()->exists('pages.blocks._'.$type))->toBeTrue()
        ->and(config('page_blocks.types'))->toHaveKey($type);
})->with(fn () => BlockSyncService::editableTypes());
