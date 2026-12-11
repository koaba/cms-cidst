<?php

dataset('routes de l editeur classique', [
    'admin.pages.blocks.index',
    'admin.pages.blocks.create',
    'admin.pages.blocks.store',
    'admin.pages.blocks.edit',
    'admin.pages.blocks.update',
    'admin.pages.blocks.destroy',
    'admin.pages.blocks.reorder',
]);

it('ne declare plus la route de l editeur classique', function (string $name) {
    expect(Route::has($name))->toBeFalse();
})->with('routes de l editeur classique');

it('ne declare plus aucune route sous admin.pages.blocks', function () {
    $restantes = collect(Route::getRoutes()->getRoutesByName())
        ->keys()
        ->filter(fn (string $name) => str_starts_with($name, 'admin.pages.blocks.'))
        ->values()
        ->all();

    expect($restantes)->toBe([]);
});

it('ne contient plus les fichiers de l editeur classique', function (string $path) {
    expect(file_exists(base_path($path)))->toBeFalse();
})->with([
    'app/Http/Controllers/Admin/PageBlockController.php',
    'app/Http/Controllers/Admin/Concerns/ManagesBlocks.php',
    'resources/views/admin/pages/blocks',
]);

it('garde le Builder comme seul editeur de blocs', function () {
    expect(Route::has('admin.pages.builder.show'))->toBeTrue()
        ->and(Route::has('admin.pages.builder.save'))->toBeTrue()
        ->and(Route::has('admin.pages.builder.pdf.store'))->toBeTrue();
});
