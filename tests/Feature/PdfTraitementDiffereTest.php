<?php

use App\Enums\PdfProcessingStatus;
use App\Models\Article;
use App\Models\Media;
use App\Models\User;
use App\Services\Environment\EnvironmentProbe;
use App\Services\PdfCompressor;
use App\Services\PdfThumbnail\PdfThumbnailProcessor;
use App\Services\WatermarkService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

function pdfDiffereEnvoi(array $extra = []): Media
{
    Role::findOrCreate('Super Admin');
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    $article = Article::factory()->create();

    test()->actingAs($admin)->put(route('admin.articles.update', $article), [
        'title' => $article->title,
        'content' => $article->content,
        'pdfs' => [UploadedFile::fake()->createWithContent('rapport.pdf', '%PDF-1.4 '.str_repeat('x', 5000))],
    ] + $extra)->assertRedirect(route('admin.articles.index'));

    return Media::where('mime_type', 'application/pdf')->firstOrFail();
}

function pdfDiffereTraiter(): void
{
    test()->artisan('pdf:process-pending')->assertSuccessful();
}

beforeEach(function () {
    Storage::fake('public');
    config(['services.pdf_compression.enabled' => true]);
});

it('filigrane a l envoi puis marque le PDF en attente de compression seule', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()->andReturn(true));

    $media = pdfDiffereEnvoi(['apply_watermark_pdfs' => '1']);

    // Le filigrane est deja pose : rien n'est a refaire pendant le traitement differe.
    expect($media->pdf_status)->toBe(PdfProcessingStatus::Pending)
        ->and($media->pdf_watermark)->toBeFalse()
        ->and($media->pdf_status_at)->not->toBeNull();
});

it('ne filigrane pas a l envoi quand il n est pas demande', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->never());

    $media = pdfDiffereEnvoi();

    expect($media->pdf_status)->toBe(PdfProcessingStatus::Pending)
        ->and($media->pdf_watermark)->toBeFalse();
});

it('filigrane tout de suite et ne marque rien quand la compression est desactivee', function () {
    config(['services.pdf_compression.enabled' => false]);
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()->andReturn(true));

    $media = pdfDiffereEnvoi(['apply_watermark_pdfs' => '1']);

    expect($media->pdf_status)->toBeNull()
        ->and($media->pdf_watermark)->toBeFalse();
});

it('filigrane a l envoi puis compresse apres, sans refiligraner, recalcule la taille et termine', function () {
    $ordre = new ArrayObject;
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()
        ->andReturnUsing(function () use ($ordre) {
            $ordre[] = 'compression';

            return true;
        }));
    // once() : un second appel pendant le traitement differe poserait le filigrane deux fois.
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()
        ->andReturnUsing(function () use ($ordre) {
            $ordre[] = 'filigrane';

            return true;
        }));

    $media = pdfDiffereEnvoi(['apply_watermark_pdfs' => '1']);
    pdfDiffereTraiter();
    $media->refresh();

    expect($ordre->getArrayCopy())->toBe(['filigrane', 'compression'])
        ->and($media->pdf_status)->toBe(PdfProcessingStatus::Done)
        ->and($media->size)->toBe(Storage::disk('public')->size($media->path));
});

/** PDF en attente tel que l'ancien contrat le laissait : filigrane differe (pdf_watermark vrai), pas encore pose. */
function pdfDiffereAncienEnAttente(): Media
{
    $media = pdfDiffereEnvoi();
    Media::whereKey($media->id)->update(['pdf_watermark' => true]);

    return $media->fresh();
}

it('traite encore un ancien PDF en attente dont le filigrane etait differe : compression puis filigrane', function () {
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

    $media = pdfDiffereAncienEnAttente();
    pdfDiffereTraiter();

    expect($ordre->getArrayCopy())->toBe(['compression', 'filigrane'])
        ->and($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Done);
});

it('compresse sans filigrane quand il n est pas demande', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->never());

    $media = pdfDiffereEnvoi();
    pdfDiffereTraiter();

    expect($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Done);
});

it('termine normalement quand la compression n allege rien', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(false));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->never());

    $media = pdfDiffereEnvoi();
    pdfDiffereTraiter();

    expect($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Done);
});

it('passe en echec quand le filigrane differe d un ancien PDF en attente echoue, sans perdre le fichier', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()->andReturn(false));

    $media = pdfDiffereAncienEnAttente();
    pdfDiffereTraiter();

    expect($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Failed)
        ->and(Storage::disk('public')->exists($media->path))->toBeTrue();
});

it('passe en echec sans exception quand le fichier a disparu', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());

    $media = pdfDiffereEnvoi();
    Storage::disk('public')->delete($media->path);
    pdfDiffereTraiter();

    expect($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Failed);
});

it('ne retraite pas un PDF deja termine ou en echec', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());

    $media = pdfDiffereEnvoi();
    Media::whereKey($media->id)->update(['pdf_status' => 'done']);
    pdfDiffereTraiter();
    Media::whereKey($media->id)->update(['pdf_status' => 'failed']);
    pdfDiffereTraiter();

    expect($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Failed);
});

it('remet en attente puis retraite les PDF en echec avec --retry-failed', function () {
    $media = pdfDiffereEnvoi();
    Media::whereKey($media->id)->update(['pdf_status' => 'failed']);

    test()->artisan('pdf:process-pending', ['--retry-failed' => true])->assertSuccessful();

    expect($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Done);
});

it('marque en echec un traitement bloque depuis trop longtemps', function () {
    config(['services.pdf_compression.timeout' => 60]);
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());

    $media = pdfDiffereEnvoi();
    Media::whereKey($media->id)->update(['pdf_status' => 'running', 'pdf_status_at' => now()->subMinutes(30)]);
    pdfDiffereTraiter();

    expect($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Failed);
});

it('ne traite pas un PDF reserve entre-temps par une autre execution', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());

    $media = pdfDiffereEnvoi();
    $pris = false;

    // Simule une seconde execution qui reserve le PDF juste apres la lecture du premier candidat.
    DB::listen(function ($requete) use ($media, &$pris) {
        if ($pris || ! str_starts_with(strtolower($requete->sql), 'select') || ! str_contains($requete->sql, 'pdf_status_at')) {
            return;
        }

        $pris = true;
        DB::table('media')->where('id', $media->id)->update(['pdf_status' => 'running', 'pdf_status_at' => now()]);
    });

    pdfDiffereTraiter();

    expect($pris)->toBeTrue()
        ->and($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Running);
});

it('laisse en cours un traitement recent', function () {
    config(['services.pdf_compression.timeout' => 60]);
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());

    $media = pdfDiffereEnvoi();
    Media::whereKey($media->id)->update(['pdf_status' => 'running', 'pdf_status_at' => now()->subMinute()]);
    pdfDiffereTraiter();

    expect($media->fresh()->pdf_status)->toBe(PdfProcessingStatus::Running);
});

function pdfDiffereGenerateurMiniatures(): PdfThumbnailProcessor
{
    $faux = new class extends PdfThumbnailProcessor
    {
        /** @var array<int, string> */
        public array $appels = [];

        public function pdfThumbnailGenerator(string $storagePath): Closure
        {
            return function (string $path) use ($storagePath): string {
                $this->appels[] = $path;
                $miniature = $storagePath.'/thumbnails/fausse.jpg';
                Storage::disk('public')->put($miniature, 'jpg');

                return $miniature;
            };
        }
    };
    app()->instance(PdfThumbnailProcessor::class, $faux);

    return $faux;
}

it('genere la miniature serveur une seule fois, a l envoi, apres le filigrane', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()->andReturn(true));
    $miniatures = pdfDiffereGenerateurMiniatures();

    $media = pdfDiffereEnvoi(['apply_watermark_pdfs' => '1']);
    pdfDiffereTraiter();

    // Le filigrane est pose avant la miniature de l'envoi : elle le montre deja, rien a regenerer.
    expect($miniatures->appels)->toHaveCount(1)
        ->and($miniatures->appels[0])->toBe($media->path);
});

it('regenere la miniature d un ancien PDF en attente apres son filigrane differe', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $this->mock(WatermarkService::class, fn ($mock) => $mock->shouldReceive('watermarkPdf')->once()->andReturn(true));
    $miniatures = pdfDiffereGenerateurMiniatures();

    $media = pdfDiffereAncienEnAttente();
    pdfDiffereTraiter();

    // Une fois a l'envoi (PDF d'origine, sans filigrane), une fois apres le filigrane differe.
    expect($miniatures->appels)->toHaveCount(2)
        ->and($miniatures->appels[1])->toBe($media->path);
});

it('ne regenere pas la miniature sans filigrane', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->once()->andReturn(true));
    $miniatures = pdfDiffereGenerateurMiniatures();

    pdfDiffereEnvoi();
    pdfDiffereTraiter();

    expect($miniatures->appels)->toHaveCount(1);
});

it('compte dans la sonde les PDF en attente depuis plus de 10 minutes', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());

    $ancien = pdfDiffereEnvoi();
    Media::whereKey($ancien->id)->update(['pdf_status_at' => now()->subMinutes(11)]);

    expect((new EnvironmentProbe)->collect()['pdf_pending_stuck'])->toBe(1);
});

it('ne compte rien dans la sonde pour un PDF recent', function () {
    $this->mock(PdfCompressor::class, fn ($mock) => $mock->shouldReceive('compress')->never());

    pdfDiffereEnvoi();

    expect((new EnvironmentProbe)->collect()['pdf_pending_stuck'])->toBe(0);
});

it('ne mesure rien dans la sonde quand la compression est desactivee', function () {
    config(['services.pdf_compression.enabled' => false]);

    expect((new EnvironmentProbe)->collect()['pdf_pending_stuck'])->toBeNull();
});

it('planifie le traitement des PDF chaque minute', function () {
    $evenements = collect(app(Schedule::class)->events())
        ->filter(fn ($evenement) => str_contains((string) $evenement->command, 'pdf:process-pending'));

    expect($evenements)->toHaveCount(1)
        ->and($evenements->first()->expression)->toBe('* * * * *')
        ->and($evenements->first()->expiresAt)->toBe(10);
});
