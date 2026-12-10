<?php

use App\Services\PageBuilder\BlockSyncService;

it('derive les types editables du catalogue, dans l ordre', function () {
    expect(BlockSyncService::editableTypes())->toBe(['texte', 'banniere_hero', 'image', 'bouton', 'citation', 'separateur', 'section_fond', 'video', 'galerie', 'pdf', 'colonnes', 'accordeon', 'sliders']);
});

it('derive les types a image unique du catalogue', function () {
    expect(BlockSyncService::mediaTypes())->toBe(['banniere_hero', 'image', 'video']);
});

it('derive les types a liste d images du catalogue', function () {
    expect(BlockSyncService::galleryTypes())->toBe(['galerie']);
});

it('derive les types conteneurs et les types imbricables du catalogue', function () {
    expect(BlockSyncService::containerTypes())->toBe(['colonnes', 'accordeon'])
        ->and(BlockSyncService::nestableTypes())->toBe(['texte', 'separateur', 'citation', 'bouton', 'image', 'video', 'section_fond', 'galerie', 'pdf']);
});
