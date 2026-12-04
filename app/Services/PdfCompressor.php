<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Allege un PDF deja stocke sur le disque 'public' avec Ghostscript, AVANT le filigrane
 * (qui reecrit le PDF page par page). Ne bloque jamais un envoi : si gs est absent, echoue
 * ou ne gagne rien, le fichier d'origine est conserve tel quel.
 */
class PdfCompressor
{
    public const QUALITIES = ['screen', 'ebook', 'printer', 'prepress', 'default'];

    public function compress(string $relativePath): bool
    {
        if (! config('services.pdf_compression.enabled')) {
            return false;
        }

        $source = Storage::disk('public')->path($relativePath);

        if (! is_file($source)) {
            return false;
        }

        $target = tempnam(sys_get_temp_dir(), 'gs_pdf_');

        try {
            $process = new Process($this->command($source, $target), null, null, null, (float) config('services.pdf_compression.timeout', 300));
            $process->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException('Ghostscript a echoue : '.trim($process->getErrorOutput()));
            }

            if (! $this->isLighterPdf($source, $target)) {
                return false;
            }

            $copied = copy($target, $source);
            clearstatcache(true, $source);

            return $copied;
        } catch (Throwable $e) {
            report($e);

            return false;
        } finally {
            if (is_file($target)) {
                @unlink($target);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    protected function command(string $source, string $target): array
    {
        $quality = (string) config('services.pdf_compression.quality', 'ebook');

        if (! in_array($quality, self::QUALITIES, true)) {
            $quality = 'ebook';
        }

        return [
            (string) config('services.pdf_compression.binary', 'gs'),
            '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER',
            '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.4',
            '-dPDFSETTINGS=/'.$quality,
            '-sOutputFile='.$target,
            $source,
        ];
    }

    private function isLighterPdf(string $source, string $candidate): bool
    {
        return file_get_contents($candidate, false, null, 0, 5) === '%PDF-'
            && filesize($candidate) < filesize($source);
    }
}
