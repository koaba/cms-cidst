<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Services\MediaOverviewService;
use Illuminate\Console\Command;

class PruneUnusedMedia extends Command
{
    protected $signature = 'media:prune';

    protected $description = 'Supprime les médias de la médiathèque qui ne sont utilisés par aucun contenu';

    public function handle(MediaOverviewService $overview)
    {
        // isInUse() est la regle unique : une couverture ou une image Open Graph n'a pas de pivot.
        $unused = Media::doesntHave('mediables')->get()
            ->reject(fn (Media $media) => $overview->isInUse($media));

        if ($unused->isEmpty()) {
            $this->info('Aucun média orphelin à supprimer.');

            return;
        }

        $count = $unused->count();

        foreach ($unused as $media) {
            $media->delete();
        }

        $this->info("{$count} média(s) orphelin(s) supprimé(s).");
    }
}
