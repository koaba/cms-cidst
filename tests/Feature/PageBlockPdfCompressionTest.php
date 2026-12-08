<?php

use App\Models\Page;
use App\Models\PdfDocument;
use App\Models\User;
use App\Services\PdfCompressor;
use App\Services\WatermarkService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/**
 * Un bloc "pdf" cree a la volee passe par BlockMediaService::resolvePdfDocument() puis
 * MediaSyncService::syncPdfDocument() : il doit etre compresse comme un document PDF classique.
 */
function blocPdfCompressionEnvoi(array $extra = []): Page
{
    $page = Page::factory()->create();

    test()->actingAs(test()->admin)->post(route('admin.pages.blocks.store', $page), [
        'type' => 'pdf',
        'pdf_source' => 'new',
        'pdf_title' => 'Notice compressee',
        // createWithContent : create() fabriquerait un fichier VIDE, que le compresseur refuse a raison.
        'pdfs' => [UploadedFile::fake()->createWithContent('notice.pdf', '%PDF-1.4 '.str_repeat('x', 5000))],
    ] + $extra)->assertSessionHasNoErrors();

    return $page;
}

function blocPdfCompressionDocument(Page $page): PdfDocument
{
    $bloc = $page->blocks()->whereNull('parent_id')->first();

    return PdfDocument::findOrFail($bloc->data['pdf_document_id']);
}

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Super Admin']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    Storage::fake('public');
    // Envoi instantane : la compression est differee (pdf:process-pending), lancee ici apres l'envoi.
    config(['services.pdf_compression.enabled' => true]);
});

it('compresse sans filigrane le PDF d un bloc pdf cree a la volee', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->never());

    $page = blocPdfCompressionEnvoi();
    $this->artisan('pdf:process-pending')->assertSuccessful();

    expect(blocPdfCompressionDocument($page)->media()->count())->toBe(1);
});

it('filigrane a l envoi puis compresse apres quand apply_watermark est coche sur un bloc pdf', function () {
    $ordre = new ArrayObject;
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()
        ->andReturnUsing(function () use ($ordre) {
            $ordre[] = 'compression';

            return true;
        }));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()
        ->andReturnUsing(function () use ($ordre) {
            $ordre[] = 'filigrane';

            return true;
        }));

    blocPdfCompressionEnvoi(['apply_watermark' => '1']);
    $this->artisan('pdf:process-pending')->assertSuccessful();

    expect($ordre->getArrayCopy())->toBe(['filigrane', 'compression']);
});

it('stocke le PDF allege d un bloc pdf et recalcule sa taille', function () {
    config(['services.pdf_compression.enabled' => true]);
    $this->app->instance(PdfCompressor::class, new class extends PdfCompressor
    {
        protected function command(string $source, string $target): array
        {
            return [PHP_BINARY, '-r', 'file_put_contents($argv[1], "\x25PDF-1.4 petit");', $target];
        }
    });

    $page = blocPdfCompressionEnvoi();
    $this->artisan('pdf:process-pending')->assertSuccessful();
    $media = blocPdfCompressionDocument($page)->media()->first();

    expect(Storage::disk('public')->get($media->path))->toBe('%PDF-1.4 petit')
        ->and($media->size)->toBe(14);
});
