<?php

use App\Enums\PdfProcessingStatus;
use App\Models\Media;
use App\Models\Page;
use App\Models\PdfCategory;
use App\Models\PdfDocument;
use App\Models\User;
use App\Services\WatermarkService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Super Admin']);
    Role::firstOrCreate(['name' => 'Publication']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    $this->page = Page::factory()->create();
    Storage::fake('public');
});

/** Un PDF non vide : create() fabriquerait un fichier vide. */
function pbpuPdf(string $nom = 'notice.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nom, '%PDF-1.4 '.str_repeat('x', 5000));
}

function pbpuEnvoi($test, array $champs = [], ?User $user = null)
{
    return $test->actingAs($user ?? $test->admin)->postJson(
        route('admin.pages.builder.pdf.store', $test->page),
        $champs + ['pdf_title' => 'Notice technique', 'pdfs' => [pbpuPdf()]],
    );
}

it('cree un document pdf non classe et renvoie son id sous la forme d une option', function () {
    $reponse = pbpuEnvoi($this)->assertCreated();

    $document = PdfDocument::where('title', 'Notice technique')->firstOrFail();
    $reponse->assertExactJson(['document' => ['value' => $document->id, 'label' => 'Notice technique']]);

    expect($document->category->name)->toBe("Non class\u{e9}")
        ->and($document->pdfs()->count())->toBe(1)
        ->and(PdfCategory::count())->toBe(1);
});

it('ne cree aucun bloc : le document n est lie qu a l enregistrement du builder', function () {
    pbpuEnvoi($this)->assertCreated();

    expect($this->page->blocks()->count())->toBe(0);
});

it('applique le filigrane immediat quand il est demande', function () {
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()->andReturn(true));

    pbpuEnvoi($this, ['apply_watermark' => true])->assertCreated();
});

it('n applique pas de filigrane quand il n est pas demande', function () {
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->never());

    pbpuEnvoi($this)->assertCreated();
});

it('filigrane a l envoi puis laisse seule la compression au traitement differe quand il est actif', function () {
    config(['services.pdf_compression.enabled' => true]);
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()->andReturn(true));

    pbpuEnvoi($this, ['apply_watermark' => true])->assertCreated();

    // Le filigrane est deja pose : le traitement differe ne doit pas le rejouer (pdf_watermark reste faux).
    $media = Media::where('mime_type', 'application/pdf')->firstOrFail();
    expect($media->pdf_status)->toBe(PdfProcessingStatus::Pending)
        ->and($media->pdf_watermark)->toBeFalse();
});

it('reutilise la categorie non classe d un envoi a l autre', function () {
    pbpuEnvoi($this)->assertCreated();
    pbpuEnvoi($this, ['pdf_title' => 'Autre notice'])->assertCreated();

    expect(PdfCategory::count())->toBe(1)->and(PdfDocument::count())->toBe(2);
});

it('refuse un envoi invalide sans rien creer', function (array $champs, string $erreur) {
    pbpuEnvoi($this, $champs)->assertStatus(422)->assertJsonValidationErrors($erreur);

    expect(PdfDocument::count())->toBe(0);
})->with([
    'sans titre' => [['pdf_title' => ''], 'pdf_title'],
    'sans fichier' => [['pdfs' => []], 'pdfs'],
    'trop de fichiers' => [['pdfs' => array_fill(0, 11, null)], 'pdfs'],
]);

it('refuse un fichier qui n est pas un pdf', function () {
    pbpuEnvoi($this, ['pdfs' => [UploadedFile::fake()->image('photo.jpg')]])
        ->assertStatus(422)->assertJsonValidationErrors('pdfs.0');

    expect(PdfDocument::count())->toBe(0);
});

it('refuse un fichier plus gros que la limite des pdf', function () {
    config(['media.max_pdf_upload_kb' => 1]);

    pbpuEnvoi($this, ['pdfs' => [UploadedFile::fake()->createWithContent('lourd.pdf', '%PDF-1.4 '.str_repeat('x', 5000))]])
        ->assertStatus(422)->assertJsonValidationErrors('pdfs.0');
});

it('autorise le role publication', function () {
    $publication = User::factory()->create();
    $publication->assignRole('Publication');

    pbpuEnvoi($this, [], $publication)->assertCreated();
});

it('refuse un utilisateur sans role', function () {
    pbpuEnvoi($this, [], User::factory()->create())->assertForbidden();

    expect(PdfDocument::count())->toBe(0);
});

it('refuse un visiteur non connecte', function () {
    $this->postJson(route('admin.pages.builder.pdf.store', $this->page), [])->assertUnauthorized();
});

it('laisse le bloc classique creer son document a la volee', function () {
    $this->actingAs($this->admin)->post(route('admin.pages.blocks.store', $this->page), [
        'type' => 'pdf', 'pdf_source' => 'new', 'pdf_title' => 'Via le classique', 'pdfs' => [pbpuPdf()],
    ])->assertSessionHasNoErrors();

    $bloc = $this->page->blocks()->whereNull('parent_id')->firstOrFail();
    expect(PdfDocument::findOrFail($bloc->data['pdf_document_id'])->title)->toBe('Via le classique');
});
