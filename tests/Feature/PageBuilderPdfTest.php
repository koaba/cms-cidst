<?php

use App\Models\Page;
use App\Models\PdfCategory;
use App\Models\PdfDocument;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Super Admin']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    $this->page = Page::factory()->create();
    $this->document = PdfDocument::create([
        'title' => 'Rapport annuel',
        'pdf_category_id' => PdfCategory::create(['name' => 'Rapports'])->id,
    ]);
});

function pbpSave($test, array $blocks)
{
    return $test->actingAs($test->admin)->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => $blocks]);
}

it('propose les documents PDF dans le champ du bloc pdf', function () {
    $this->actingAs($this->admin)->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', function (array $builder) {
            $field = collect($builder['types']['pdf']['fields'])->firstWhere('key', 'pdf_document_id');

            expect($builder['types']['pdf']['creatable'])->toBeTrue()
                ->and(collect($field['options'])->pluck('value')->all())->toBe(['', $this->document->id]);

            return true;
        });
});

it('cree un bloc pdf lie a un document existant, id stocke en entier', function () {
    pbpSave($this, [['type' => 'pdf', 'data' => ['title' => 'Nos rapports', 'pdf_document_id' => (string) $this->document->id]]])
        ->assertOk();

    $block = $this->page->blocks()->firstOrFail();
    expect($block->data)->toBe(['title' => 'Nos rapports', 'pdf_document_id' => $this->document->id]);
});

it('refuse un bloc pdf sans document ou avec un document inconnu', function (mixed $id) {
    pbpSave($this, [['type' => 'pdf', 'data' => ['title' => 'X', 'pdf_document_id' => $id]]])
        ->assertStatus(422)->assertJsonValidationErrors('blocks.0.data.pdf_document_id');

    expect($this->page->blocks()->count())->toBe(0);
})->with(['vide' => [''], 'inconnu' => [999999]]);
