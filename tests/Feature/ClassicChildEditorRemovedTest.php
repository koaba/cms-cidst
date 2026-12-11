<?php

use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

dataset('routes des enfants classiques', [
    'admin.pages.blocks.columns.create',
    'admin.pages.blocks.columns.store',
    'admin.pages.blocks.columns.edit',
    'admin.pages.blocks.columns.update',
    'admin.pages.blocks.columns.destroy',
    'admin.pages.blocks.items.store',
    'admin.pages.blocks.items.edit',
    'admin.pages.blocks.items.update',
    'admin.pages.blocks.items.destroy',
    'admin.pages.blocks.items.reorder',
    'admin.pages.blocks.items.content.create',
    'admin.pages.blocks.items.content.store',
    'admin.pages.blocks.items.content.edit',
    'admin.pages.blocks.items.content.update',
    'admin.pages.blocks.items.content.destroy',
]);

it('ne declare plus la route classique', function (string $name) {
    expect(Route::has($name))->toBeFalse();
})->with('routes des enfants classiques');

it('ne contient plus les controleurs des enfants classiques', function (string $class) {
    expect(class_exists($class))->toBeFalse();
})->with([
    'App\\Http\\Controllers\\Admin\\ColumnChildBlockController',
    'App\\Http\\Controllers\\Admin\\AccordionItemController',
    'App\\Http\\Controllers\\Admin\\AccordionItemContentController',
]);

it('affiche la page classique d un bloc colonnes sans la zone des enfants', function () {
    $page = Page::factory()->create();
    $block = $page->blocks()->create(['type' => 'colonnes', 'data' => ['column_count' => 2], 'order' => 0]);

    $this->actingAs(adminUser())->get(route('admin.pages.blocks.edit', [$page, $block->id]))
        ->assertOk()
        ->assertDontSee('Contenu des colonnes');
});

it('affiche la page classique d un bloc accordeon sans la zone des items', function () {
    $page = Page::factory()->create();
    $block = $page->blocks()->create(['type' => 'accordeon', 'data' => [], 'order' => 0]);

    $this->actingAs(adminUser())->get(route('admin.pages.blocks.edit', [$page, $block->id]))
        ->assertOk()
        ->assertDontSee('Items de l', false);
});
