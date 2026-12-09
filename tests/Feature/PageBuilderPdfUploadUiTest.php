<?php

use App\Models\Page;
use App\Models\SiteSetting;
use App\Services\PageBuilder\BlockFieldCatalog;

beforeEach(function () {
    $this->page = Page::factory()->create();
});

it('donne au builder l url d envoi et les limites des pdf', function () {
    $this->actingAs(adminUser())
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertOk()
        ->assertViewHas('builder', function (array $builder) {
            expect($builder['pdfUploadUrl'])->toBe(route('admin.pages.builder.pdf.store', $this->page))
                ->and($builder['pdfMaxCount'])->toBe((int) config('media.max_pdfs'))
                ->and($builder['pdfMaxFileBytes'])->toBe((int) config('media.max_pdf_upload_kb') * 1024);

            return true;
        });
});

it('donne la meme configuration d envoi a un compte Publication', function () {
    $this->actingAs(publicationUser())
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertOk()
        ->assertViewHas('builder', fn (array $builder) => $builder['pdfUploadUrl'] === route('admin.pages.builder.pdf.store', $this->page));
});

it('reprend le reglage du site pour le filigrane par defaut', function (bool $enabled) {
    SiteSetting::current()->forceFill(['pdf_watermark_default_enabled' => $enabled])->save();

    $this->actingAs(adminUser())
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertViewHas('builder', fn (array $builder) => $builder['pdfWatermarkDefault'] === $enabled);
})->with([true, false]);

it('affiche dans le builder le formulaire d envoi avec ses commandes', function () {
    $this->actingAs(adminUser())
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertOk()
        ->assertSee('showsPdfUpload', false)
        ->assertSee('Envoyer un nouveau PDF')
        ->assertSee('id="pdf-upload-files"', false)
        ->assertSee('id="pdf-upload-title"', false)
        ->assertSee('Appliquer le filigrane')
        ->assertSee('Envoyer le PDF')
        ->assertSee('uploadPdf()', false)
        ->assertSee('setPdfFiles(', false)
        ->assertSee('removePdfFile(', false)
        ->assertSee('id="pdf-upload-errors" role="alert"', false);
});

it('ne marque pas la page modifiee quand on remplit le formulaire d envoi', function () {
    $this->actingAs(adminUser())
        ->get(route('admin.pages.builder.show', $this->page))
        ->assertSee('id="pdf-upload" x-on:input.stop x-on:change.stop', false);
});

it('utilise dans la vue des methodes qui existent dans le script du builder', function () {
    $script = file_get_contents(resource_path('js/admin/page-builder.js'));
    $view = file_get_contents(resource_path('views/admin/pages/builder.blade.php'));

    foreach (['setPdfFiles', 'removePdfFile', 'uploadPdf'] as $method) {
        expect($view)->toContain($method.'(')
            ->and($script)->toContain($method.'(');
    }

    expect($view)->toContain('showsPdfUpload')
        ->and($script)->toContain('get showsPdfUpload');
});

it('invite a envoyer un nouveau document depuis le bloc plutot qu a quitter le builder', function () {
    $field = collect(BlockFieldCatalog::for('pdf')['fields'])->firstWhere('key', 'pdf_document_id');

    expect($field['help'])->toContain('envoyez-en un nouveau')
        ->and($field['help'])->not->toContain('utilisez d\'abord le menu');
});
