<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Services\Backup\BackupRestorer;
use App\Services\Backup\RestoreRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

class RestorePendingBackup extends Command
{
    protected $signature = 'backup:restore-pending';

    protected $description = "Execute la restauration demand\u{e9}e depuis l'administration (base + fichiers d'une sauvegarde compl\u{e8}te)";

    public function handle(RestoreRequest $request, BackupRestorer $restorer): int
    {
        $request->expireStale();

        $directory = $request->state()['directory'];

        // Reservation atomique : une seule execution prend la demande, meme si le planificateur en lance deux.
        if (! $request->start()) {
            return self::SUCCESS;
        }

        $backup = $directory === null ? null : Backup::where('directory', $directory)->first();

        if ($backup === null) {
            $request->fail('Sauvegarde introuvable : '.($directory ?? 'inconnue').". Rien n'a \u{e9}t\u{e9} modifi\u{e9}.");
            $this->error('Sauvegarde introuvable : '.$directory);

            return self::FAILURE;
        }

        try {
            $safety = $restorer->restore($backup);
        } catch (Throwable $e) {
            report($e);
            $request->fail(Str::limit($e->getMessage(), 500));
            $this->error('Restauration impossible : '.$e->getMessage());

            return self::FAILURE;
        }

        $request->finish((string) $safety->directory);
        $this->info('Restauration terminee. Etat precedent conserve dans la sauvegarde '.$safety->directory.'.');

        return self::SUCCESS;
    }
}
