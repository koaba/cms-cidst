<?php

namespace App\Services;

use App\Enums\PdfProcessingStatus;
use App\Models\Media;
use App\Services\PdfThumbnail\PdfThumbnailProcessor;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Traitement differe d'un PDF deja envoye : compression, puis recalcul de la taille. Le filigrane est
 * pose a l'envoi (MediaSyncService::pdfCallback) et n'est PAS rejoue ici.
 *
 * Compatibilite : un Media encore en attente depuis l'ancien contrat (pdf_watermark vrai : filigrane
 * differe, jamais pose) est filigrane apres la compression (le filigrane reecrit le PDF page par page),
 * et sa miniature serveur est regeneree (celle de l'envoi montrait la page SANS filigrane).
 *
 * Appele par la commande pdf:process-pending, qui reserve le Media (statut "en cours") avant.
 * Ne leve jamais d'exception : le PDF deja stocke reste servi en cas de probleme.
 */
class PdfPostProcessor
{
    public function __construct(
        private readonly PdfCompressor $compressor,
        private readonly WatermarkService $watermark,
        private readonly PdfThumbnailProcessor $thumbnails,
    ) {}

    public function process(Media $media): void
    {
        try {
            $disk = Storage::disk('public');

            if (! $media->path || ! $disk->exists($media->path)) {
                $this->finish($media, PdfProcessingStatus::Failed);

                return;
            }

            $this->compressor->compress($media->path);

            $status = PdfProcessingStatus::Done;
            $updates = [];

            if ($media->pdf_watermark) {
                if ($this->watermark->watermarkPdf($media->path) === false) {
                    $status = PdfProcessingStatus::Failed;
                } else {
                    $updates['thumbnail_path'] = $this->refreshThumbnail($media);
                }
            }

            $this->finish($media, $status, array_filter($updates, fn ($value) => $value !== null) + [
                'size' => $disk->size($media->path),
            ]);
        } catch (Throwable $e) {
            report($e);
            $this->finish($media, PdfProcessingStatus::Failed);
        }
    }

    /**
     * Regenere la miniature serveur a partir du PDF filigrane. Le nom est deterministe (meme
     * dossier, meme nom de fichier) : elle remplace l'ancienne. Null si le serveur ne sait pas
     * en produire (la miniature existante est alors conservee).
     */
    private function refreshThumbnail(Media $media): ?string
    {
        $generate = $this->thumbnails->pdfThumbnailGenerator(dirname($media->path));
        $new = $generate($media->path);

        if ($new !== null && $media->thumbnail_path && $media->thumbnail_path !== $new) {
            Storage::disk('public')->delete($media->thumbnail_path);
        }

        return $new;
    }

    /** @param  array<string, mixed>  $extra */
    private function finish(Media $media, PdfProcessingStatus $status, array $extra = []): void
    {
        try {
            $media->updateQuietly($extra + [
                'pdf_status' => $status,
                'pdf_status_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
