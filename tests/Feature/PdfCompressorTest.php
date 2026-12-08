<?php

use App\Models\Article;
use App\Models\User;
use App\Services\PdfCompressor;
use App\Services\WatermarkService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/**
 * Faux Ghostscript : un script PHP qui ecrit dans le fichier de sortie (argument 1).
 * Portable (Windows compris) et independant de la presence reelle de gs.
 */
function pdfCompressionFake(string $code): PdfCompressor
{
    return new class($code) extends PdfCompressor
    {
        public function __construct(private readonly string $code) {}

        protected function command(string $source, string $target): array
        {
            return [PHP_BINARY, '-r', $this->code, $target];
        }
    };
}

function pdfCompressionEnvoi(array $extra = []): void
{
    Role::findOrCreate('Super Admin');
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    $article = Article::factory()->create();

    test()->actingAs($admin)->put(route('admin.articles.update', $article), [
        'title' => $article->title,
        'content' => $article->content,
        'pdfs' => [UploadedFile::fake()->create('rapport.pdf', 100, 'application/pdf')],
    ] + $extra)->assertRedirect(route('admin.articles.index'));
}

beforeEach(function () {
    Storage::fake('public');
    config(['services.pdf_compression.enabled' => true]);
    $this->original = '%PDF-1.4 '.str_repeat('x', 5000);
    Storage::disk('public')->put('t/doc.pdf', $this->original);
});

it('ne fait rien quand la compression est desactivee', function () {
    config(['services.pdf_compression.enabled' => false]);

    $result = pdfCompressionFake('file_put_contents($argv[1], "\x25PDF-1.4 petit");')->compress('t/doc.pdf');

    expect($result)->toBeFalse()
        ->and(Storage::disk('public')->get('t/doc.pdf'))->toBe($this->original);
});

it('remplace le PDF quand le resultat est plus leger', function () {
    $result = pdfCompressionFake('file_put_contents($argv[1], "\x25PDF-1.4 petit");')->compress('t/doc.pdf');

    expect($result)->toBeTrue()
        ->and(Storage::disk('public')->get('t/doc.pdf'))->toBe('%PDF-1.4 petit');
});

it('garde l\'original quand le resultat n\'est pas plus leger', function () {
    $result = pdfCompressionFake('file_put_contents($argv[1], "\x25PDF-1.4 ".str_repeat("y", 9000));')->compress('t/doc.pdf');

    expect($result)->toBeFalse()
        ->and(Storage::disk('public')->get('t/doc.pdf'))->toBe($this->original);
});

it('refuse une sortie qui n\'est pas un PDF', function () {
    $result = pdfCompressionFake('file_put_contents($argv[1], "pas un pdf");')->compress('t/doc.pdf');

    expect($result)->toBeFalse()
        ->and(Storage::disk('public')->get('t/doc.pdf'))->toBe($this->original);
});

it('ne bloque jamais quand Ghostscript echoue', function () {
    $result = pdfCompressionFake('file_put_contents($argv[1], "\x25PDF-1.4 petit"); exit(3);')->compress('t/doc.pdf');

    expect($result)->toBeFalse()
        ->and(Storage::disk('public')->get('t/doc.pdf'))->toBe($this->original);
});

it('ne bloque jamais quand le binaire est introuvable', function () {
    config(['services.pdf_compression.binary' => '/introuvable/gs-inexistant']);

    expect((new PdfCompressor)->compress('t/doc.pdf'))->toBeFalse()
        ->and(Storage::disk('public')->get('t/doc.pdf'))->toBe($this->original);
});

it('ignore un fichier inexistant', function () {
    expect((new PdfCompressor)->compress('t/absent.pdf'))->toBeFalse();
});

it('revient a la qualite ebook pour un reglage inconnu et accepte les reglages valides', function () {
    $outil = new class extends PdfCompressor
    {
        public function cmd(string $source, string $target): array
        {
            return $this->command($source, $target);
        }
    };

    config(['services.pdf_compression.quality' => 'nimporte']);
    expect($outil->cmd('a.pdf', 'b.pdf'))->toContain('-dPDFSETTINGS=/ebook');

    config(['services.pdf_compression.quality' => 'screen']);
    expect($outil->cmd('a.pdf', 'b.pdf'))->toContain('-dPDFSETTINGS=/screen');
});

it('applique le filigrane a l\'envoi puis compresse en differe', function () {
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

    pdfCompressionEnvoi(['apply_watermark_pdfs' => '1']);
    $this->artisan('pdf:process-pending')->assertSuccessful();

    expect($ordre->getArrayCopy())->toBe(['filigrane', 'compression']);
});

it('compresse meme quand le filigrane n\'est pas demande', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->never());

    pdfCompressionEnvoi();
    $this->artisan('pdf:process-pending')->assertSuccessful();
});
