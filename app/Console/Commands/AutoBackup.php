<?php

namespace App\Console\Commands;

use App\Enums\BackupStatus;
use App\Models\Backup;
use App\Services\Backup\BackupSettings;
use App\Services\Backup\RestoreRequest;
use Illuminate\Console\Command;

class AutoBackup extends Command
{
    protected $signature = 'backup:auto';

    protected $description = 'Demande la sauvegarde automatique si elle est due (options de Administration > Sauvegardes)';

    public function handle(BackupSettings $settings, RestoreRequest $restore): int
    {
        // Une sauvegarde ou une restauration deja en cours : on reessaie a l'heure suivante (aucune demande automatique n'est encore comptee).
        if (! $settings->isDue(now()) || Backup::active()->exists() || $restore->isActive()) {
            return self::SUCCESS;
        }

        Backup::create([
            'status' => BackupStatus::Pending,
            'scope' => $settings->all()['scope'],
            'automatic' => true,
        ]);

        $this->info('Sauvegarde automatique demandee.');

        return self::SUCCESS;
    }
}
