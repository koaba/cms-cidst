<?php

use App\Models\Category;
use App\Models\User;
use App\Services\PdfCompressor;
use App\Services\WatermarkService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

function categoriePdfCompressionAdmin(): User
{
    Role::findOrCreate('Super Admin');
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');

    return $admin;
}

function categoriePdfCompressionFichier(): UploadedFile
{
    // create() fabrique un fichier VIDE (seule la taille rapportee est fausse) : le compresseur
    // refuse, a raison, de "remplacer" un fichier vide. Il faut un vrai contenu PDF.
    return UploadedFile::fake()->createWithContent('brochure.pdf', '%PDF-1.4 '.str_repeat('x', 5000));
}

beforeEach(function () {
    Storage::fake('public');
    // Envoi instantane : la compression est differee (pdf:process-pending), lancee ici apres l'envoi.
    config(['services.pdf_compression.enabled' => true]);
});

it('compresse sans filigrane a la creation quand la case n est pas cochee', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->never());

    $this->actingAs(categoriePdfCompressionAdmin())->post(route('admin.categories.store'), [
        'name' => 'Categorie compressee',
        'pdfs' => [categoriePdfCompressionFichier()],
    ])->assertRedirect(route('admin.categories.index'));

    $this->artisan('pdf:process-pending')->assertSuccessful();

    expect(Category::where('name', 'Categorie compressee')->first()->pdfs)->toHaveCount(1);
});

it('filigrane a l envoi puis compresse apres quand la case est cochee', function () {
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

    $this->actingAs(categoriePdfCompressionAdmin())->post(route('admin.categories.store'), [
        'name' => 'Categorie filigranee',
        'apply_watermark_pdfs' => '1',
        'pdfs' => [categoriePdfCompressionFichier()],
    ])->assertRedirect(route('admin.categories.index'));

    $this->artisan('pdf:process-pending')->assertSuccessful();

    expect($ordre->getArrayCopy())->toBe(['filigrane', 'compression']);
});

it('compresse sans filigrane a la modification quand la case n est pas cochee', function () {
    $category = Category::create(['name' => 'Existante']);
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->never());

    $this->actingAs(categoriePdfCompressionAdmin())->put(route('admin.categories.update', $category), [
        'name' => 'Existante',
        'pdfs' => [categoriePdfCompressionFichier()],
    ])->assertRedirect(route('admin.categories.index'));

    $this->artisan('pdf:process-pending')->assertSuccessful();

    expect($category->fresh()->pdfs)->toHaveCount(1);
});

it('filigrane a la modification quand la case est cochee', function () {
    $category = Category::create(['name' => 'Existante']);
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()->andReturn(true));

    $this->actingAs(categoriePdfCompressionAdmin())->put(route('admin.categories.update', $category), [
        'name' => 'Existante',
        'apply_watermark_pdfs' => '1',
        'pdfs' => [categoriePdfCompressionFichier()],
    ])->assertRedirect(route('admin.categories.index'));

    $this->artisan('pdf:process-pending')->assertSuccessful();
});

it('stocke le PDF allege et recalcule sa taille pour une categorie', function () {
    // report() est muet en test (LOG_CHANNEL=null) : on capte les erreurs avalees par compress()
    // pour que l'echec, s'il y en a un, dise POURQUOI Ghostscript n'a rien remplace.
    Exceptions::fake();
    config(['services.pdf_compression.enabled' => true]);

    $compresseur = new class extends PdfCompressor
    {
        public ?bool $resultat = null;

        public function compress(string $relativePath): bool
        {
            return $this->resultat = parent::compress($relativePath);
        }

        protected function command(string $source, string $target): array
        {
            return [PHP_BINARY, '-r', 'file_put_contents($argv[1], "\x25PDF-1.4 petit");', $target];
        }
    };
    $this->app->instance(PdfCompressor::class, $compresseur);

    $this->actingAs(categoriePdfCompressionAdmin())->post(route('admin.categories.store'), [
        'name' => 'Categorie allegee',
        'pdfs' => [categoriePdfCompressionFichier()],
    ])->assertRedirect(route('admin.categories.index'));

    $this->artisan('pdf:process-pending')->assertSuccessful();

    Exceptions::throwFirstReported();

    $media = Category::where('name', 'Categorie allegee')->first()->pdfs->first();

    expect($compresseur->resultat)->toBeTrue()
        ->and(Storage::disk('public')->get($media->path))->toBe('%PDF-1.4 petit')
        ->and($media->size)->toBe(14);
});

it('ne bloque pas l envoi quand Ghostscript est introuvable', function () {
    config([
        'services.pdf_compression.enabled' => true,
        'services.pdf_compression.binary' => '/introuvable/gs-inexistant',
    ]);

    $this->actingAs(categoriePdfCompressionAdmin())->post(route('admin.categories.store'), [
        'name' => 'Categorie resistante',
        'pdfs' => [categoriePdfCompressionFichier()],
    ])->assertRedirect(route('admin.categories.index'));

    $this->artisan('pdf:process-pending')->assertSuccessful();

    expect(Category::where('name', 'Categorie resistante')->first()->pdfs)->toHaveCount(1);
});

it('refuse une valeur invalide pour la case filigrane', function () {
    $this->actingAs(categoriePdfCompressionAdmin())->post(route('admin.categories.store'), [
        'name' => 'Categorie invalide',
        'apply_watermark_pdfs' => 'peut-etre',
        'pdfs' => [categoriePdfCompressionFichier()],
    ])->assertSessionHasErrors('apply_watermark_pdfs');
});

it('propose la case filigrane sur le formulaire de creation', function () {
    $this->actingAs(categoriePdfCompressionAdmin())->get(route('admin.categories.create'))
        ->assertOk()
        ->assertSee('name="apply_watermark_pdfs"', false);
});

it('propose la case filigrane sur le formulaire de modification', function () {
    $category = Category::create(['name' => 'Existante']);

    $this->actingAs(categoriePdfCompressionAdmin())->get(route('admin.categories.edit', $category))
        ->assertOk()
        ->assertSee('name="apply_watermark_pdfs"', false);
});
