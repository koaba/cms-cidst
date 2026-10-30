<?php

use App\Models\Page;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Super Admin']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    $this->page = Page::factory()->create();
});

it('annonce les options design du type texte', function () {
    $builder = $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertOk()
        ->viewData('builder');

    expect($builder['types']['texte']['design'])->toBe(['align'])
        ->and($builder['types']['bouton'])->not->toHaveKey('design');
});

it('expose data.design d un bloc texte', function () {
    $this->page->blocks()->create([
        'type' => 'texte',
        'data' => ['content' => 'x', 'design' => ['align' => 'center']],
        'order' => 0,
    ]);

    $builder = $this->actingAs($this->admin)
        ->get(route('admin.pages.builder.show', $this->page))
        ->viewData('builder');

    expect($builder['blocks'][0]['data']['design'])->toBe(['align' => 'center']);
});