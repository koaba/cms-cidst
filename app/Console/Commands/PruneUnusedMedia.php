<?php

namespace App\Console\Commands;

use App\Services\MediaOverviewService;
use Illuminate\Console\Command;

class PruneUnusedMedia extends Command
{
    protected $signature = 'media:prune';

    protected $description = 'Supprime les médias de la médiathèque qui ne sont utilisés par aucun contenu';

    public function handle(MediaOverviewService $overview): void
    {
        $count = $overview->pruneUnused();

        $this->info($count === 0 ? 'Aucun média orphelin à supprimer.' : "{$count} média(s) orphelin(s) supprimé(s).");
    }
}
