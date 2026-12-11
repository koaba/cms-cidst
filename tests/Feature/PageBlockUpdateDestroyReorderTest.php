<?php

use App\Models\Page;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Super Admin']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
});

// -----------------------------------------------------------------
// reorder() - blocs racine
// -----------------------------------------------------------------

it('reordonne les blocs racine d\'une page', function () {
    $page = Page::factory()->create();
    $this->actingAs($this->admin)->post(route('admin.pages.blocks.store', $page), ['type' => 'texte', 'content' => 'A']);
    $this->actingAs($this->admin)->post(route('admin.pages.blocks.store', $page), ['type' => 'texte', 'content' => 'B']);
    $blocks = $page->blocks()->whereNull('parent_id')->orderBy('order')->get();
    $blockA = $blocks[0];
    $blockB = $blocks[1];

    $response = $this->actingAs($this->admin)->post(
        route('admin.pages.blocks.reorder', $page),
        ['order' => [$blockB->id, $blockA->id]]
    );

    $response->assertJson(['success' => true]);
    expect($blockB->fresh()->order)->toBe(0);
    expect($blockA->fresh()->order)->toBe(1);
});

it('rejette un reorder avec un id de bloc inexistant', function () {
    $page = Page::factory()->create();

    $response = $this->actingAs($this->admin)->post(
        route('admin.pages.blocks.reorder', $page),
        ['order' => [99999]]
    );

    $response->assertSessionHasErrors('order.0');
});

it('rejette un reorder avec l\'id d\'un bloc d\'une autre page', function () {
    $pageA = Page::factory()->create();
    $pageB = Page::factory()->create();
    $this->actingAs($this->admin)->post(route('admin.pages.blocks.store', $pageA), ['type' => 'texte', 'content' => 'A1']);
    $this->actingAs($this->admin)->post(route('admin.pages.blocks.store', $pageB), ['type' => 'texte', 'content' => 'Bloc de B']);
    $blockA = $pageA->blocks()->whereNull('parent_id')->first();
    $blockOfB = $pageB->blocks()->whereNull('parent_id')->first();
    $orderA = $blockA->order;
    $orderB = $blockOfB->order;

    $response = $this->actingAs($this->admin)->post(
        route('admin.pages.blocks.reorder', $pageA),
        ['order' => [$blockOfB->id, $blockA->id]]
    );

    $response->assertSessionHasErrors('order');
    expect($blockA->fresh()->order)->toBe($orderA);
    expect($blockOfB->fresh()->order)->toBe($orderB);
});

it('rejette un reorder avec l\'id d\'un bloc enfant de la meme page', function () {
    $page = Page::factory()->create();
    $this->actingAs($this->admin)->post(route('admin.pages.blocks.store', $page), ['type' => 'texte', 'content' => 'Racine']);
    $this->actingAs($this->admin)->post(route('admin.pages.blocks.store', $page), ['type' => 'colonnes', 'column_count' => '2']);
    $texte = $page->blocks()->whereNull('parent_id')->where('type', 'texte')->first();
    $colonnes = $page->blocks()->whereNull('parent_id')->where('type', 'colonnes')->first();
    $child = $page->blocks()->create([
        'type' => 'texte', 'data' => ['content' => 'Enfant'], 'order' => 0,
        'parent_id' => $colonnes->id, 'slot_index' => 0,
    ]);
    $orderTexte = $texte->order;
    $orderChild = $child->order;

    $response = $this->actingAs($this->admin)->post(
        route('admin.pages.blocks.reorder', $page),
        ['order' => [$child->id, $texte->id]]
    );

    $response->assertSessionHasErrors('order');
    expect($texte->fresh()->order)->toBe($orderTexte);
    expect($child->fresh()->order)->toBe($orderChild);
});
