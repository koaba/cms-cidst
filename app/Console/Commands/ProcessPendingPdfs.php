<?php

namespace App\Console\Commands;

use App\Enums\PdfProcessingStatus;
use App\Models\Media;
use App\Services\PdfPostProcessor;
use Illuminate\Console\Command;

class ProcessPendingPdfs extends Command
{
    protected $signature = 'pdf:process-pending {--retry-failed : Remet aussi en attente les PDF en echec avant le traitement}';

    protected $description = "Compresse les PDF envoy\u{e9}s depuis l'administration (traitement diff\u{e9}r\u{e9}, hors requ\u{ea}te web ; le filigrane est pos\u{e9} \u{e0} l'envoi)";

    public function handle(PdfPostProcessor $processor): int
    {
        // Ghostscript peut durer plusieurs minutes sur un gros PDF : aucune limite PHP en CLI.
        set_time_limit(0);

        Media::pdfStale()->update([
            'pdf_status' => PdfProcessingStatus::Failed->value,
            'pdf_status_at' => now(),
        ]);

        if ($this->option('retry-failed')) {
            Media::where('pdf_status', PdfProcessingStatus::Failed->value)->update([
                'pdf_status' => PdfProcessingStatus::Pending->value,
                'pdf_status_at' => now(),
            ]);
        }

        $processed = 0;

        while (($media = $this->claimNext()) !== null) {
            $processor->process($media);
            $processed++;
        }

        if ($processed > 0) {
            $this->info("PDF trait\u{e9}s : {$processed}");
        }

        return self::SUCCESS;
    }

    /** Reserve le plus ancien PDF en attente ; l'UPDATE conditionnel protege de deux executions simultanees. */
    private function claimNext(): ?Media
    {
        $candidate = Media::pdfPending()->orderBy('pdf_status_at')->orderBy('id')->first();

        if ($candidate === null) {
            return null;
        }

        $claimed = Media::whereKey($candidate->id)
            ->where('pdf_status', PdfProcessingStatus::Pending->value)
            ->update([
                'pdf_status' => PdfProcessingStatus::Running->value,
                'pdf_status_at' => now(),
            ]);

        return $claimed === 1 ? $candidate->fresh() : null;
    }
}
