<?php

use App\Blocks\Rules\PdfRules;
use App\Models\Page;
use App\Models\PdfCategory;
use App\Models\PdfDocument;
use App\Services\PageBuilder\BlockFieldCatalog;
use Illuminate\Support\Facades\Validator;

beforeEach(function () {
    $this->page = Page::factory()->create();
    $this->document = PdfDocument::create([
        'title' => 'Rapport annuel',
        'pdf_category_id' => PdfCategory::create(['name' => 'Rapports'])->id,
    ]);
});

function pbdSave($test, array $blocks)
{
    return $test->actingAs(adminUser())
        ->postJson(route('admin.pages.builder.save', $test->page), ['blocks' => $blocks]);
}

it('declare les quatre options de design dans les regles du bloc pdf', function () {
    $keys = array_keys((new PdfRules)->rules(true));

    expect($keys)->toContain('design.align', 'design.width', 'design.padding', 'design.background');
});

it('refuse un alignement hors liste sur le bloc pdf', function () {
    $v = Validator::make(
        ['pdf_source' => 'existing', 'pdf_document_id' => $this->document->id, 'design' => ['align' => 'diagonal']],
        (new PdfRules)->rules(true)
    );

    expect($v->fails())->toBeTrue()
        ->and($v->errors()->keys())->toContain('design.align');
});

it('decrit les options de design du bloc pdf hors de fields et defaults', function () {
    $definition = BlockFieldCatalog::for('pdf');

    expect(array_column($definition['design']['fields'], 'key'))->toBe(['align', 'width', 'padding', 'background'])
        ->and(array_column($definition['fields'], 'key'))->not->toContain('design')
        ->and($definition['defaults'])->not->toHaveKey('design');
});

it('enregistre data.design d un bloc pdf depuis le builder', function () {
    pbdSave($this, [[
        'type' => 'pdf',
        'data' => ['title' => 'Nos rapports', 'pdf_document_id' => $this->document->id, 'design' => ['align' => 'center']],
    ]])->assertOk();

    expect($this->page->blocks()->firstOrFail()->data['design'])->toBe(['align' => 'center']);
});

it('refuse une option de design invalide sur le bon champ du bloc pdf', function () {
    pbdSave($this, [[
        'type' => 'pdf',
        'data' => ['pdf_document_id' => $this->document->id, 'design' => ['align' => 'diagonal']],
    ]])->assertStatus(422)->assertJsonValidationErrors(['blocks.0.data.design.align']);

    expect($this->page->blocks()->count())->toBe(0);
});

it('rend la classe de design choisie sur la page publique', function (string $key, string $value, string $class) {
    $this->page->blocks()->create([
        'type' => 'pdf',
        'data' => ['pdf_document_id' => $this->document->id, 'design' => [$key => $value]],
        'order' => 0,
    ]);

    $this->get(route('pages.show', $this->page))
        ->assertOk()
        ->assertSee('pdf-block', false)
        ->assertSee($class, false);
})->with([
    'alignement' => ['align', 'center', 'text-center'],
    'largeur' => ['width', 'narrow', 'max-w-2xl'],
    'espacement' => ['padding', 'lg', 'py-12'],
    'fond' => ['background', 'soft', 'bg-cidst-primary/10'],
]);

it('rend le bloc pdf sans classe de design quand rien n est choisi', function () {
    $this->page->blocks()->create([
        'type' => 'pdf',
        'data' => ['title' => 'Nos rapports', 'pdf_document_id' => $this->document->id],
        'order' => 0,
    ]);

    $this->get(route('pages.show', $this->page))
        ->assertOk()
        ->assertSee('Nos rapports')
        ->assertDontSee('text-center', false)
        ->assertDontSee('max-w-2xl', false)
        ->assertDontSee('py-12', false);
});

it('conserve data.design quand l editeur classique modifie un bloc pdf', function () {
    $block = $this->page->blocks()->create([
        'type' => 'pdf',
        'data' => ['title' => 'Avant', 'pdf_document_id' => $this->document->id, 'design' => ['align' => 'center']],
        'order' => 0,
    ]);

    $this->actingAs(adminUser())
        ->put(route('admin.pages.blocks.update', [$this->page, $block->id]), [
            'title' => 'Apres',
            'pdf_source' => 'existing',
            'pdf_document_id' => $this->document->id,
        ])
        ->assertRedirect();

    $data = $block->fresh()->data;

    expect($data['title'])->toBe('Apres')
        ->and($data['design'] ?? null)->toBe(['align' => 'center']);
});
