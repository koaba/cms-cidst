<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Services\Backup\BackupRestorer;
use Illuminate\Console\Command;
use Throwable;

class RestoreBackup extends Command
{
    public const QUESTION = 'Remplacer la base ET les fichiers actuels par ceux de cette sauvegarde ? Une sauvegarde de securite de l\'etat actuel est faite avant.';

    protected $signature = 'backup:restore {sauvegarde : Id ou nom du dossier (AAAAMMJJ-HHMMSS)} {--force : Sans confirmation}';

    protected $description = "Restaure la base et les fichiers d'une sauvegarde (verification, sauvegarde de securite, maintenance)";

    public function handle(BackupRestorer $restorer): int
    {
        $backup = $this->resolve((string) $this->argument('sauvegarde'));

        if ($backup === null) {
            $this->error('Sauvegarde introuvable : '.$this->argument('sauvegarde'));

            return self::FAILURE;
        }

        $this->line('Sauvegarde '.$backup->directory.' ('.$backup->scope->label().')');

        if (! $backup->scope->includesDatabase() || ! $backup->scope->includesFiles()) {
            $this->warn('Sauvegarde partielle : '.$backup->scope->label().' seulement. Base et fichiers ne seront pas tous deux ramenes au meme instant.');
        }

        if (! $this->option('force') && ! $this->confirm(self::QUESTION)) {
            return self::FAILURE;
        }

        try {
            $safety = $restorer->restore($backup);
        } catch (Throwable $e) {
            report($e);
            $this->error('Restauration impossible : '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Restauration terminee. Etat precedent conserve dans la sauvegarde '.$safety->directory.'.');

        return self::SUCCESS;
    }

    private function resolve(string $reference): ?Backup
    {
        if (preg_match(Backup::DIRECTORY_PATTERN, $reference)) {
            return Backup::where('directory', $reference)->first();
        }

        return ctype_digit($reference) ? Backup::find((int) $reference) : null;
    }
}
