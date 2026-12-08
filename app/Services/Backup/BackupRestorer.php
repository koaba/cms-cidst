<?php

namespace App\Services\Backup;

use App\Enums\BackupScope;
use App\Enums\BackupStatus;
use App\Models\Backup;
use Generator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Restaure la base ET les fichiers d'UNE MEME sauvegarde (jamais l'un sans l'autre quand elle contient les deux).
 *
 * Ordre : verification complete AVANT toute modification, mise en maintenance, sauvegarde de securite de l'etat
 * actuel, import de la base, extraction des fichiers, vidage du cache, remise en service (toujours, meme en echec).
 * Le dump est un mysqldump standard (DROP TABLE IF EXISTS) : les tables de la sauvegarde remplacent les actuelles.
 * Les fichiers extraits ecrasent ceux de l'archive ; ceux crees depuis restent (orphelins invisibles).
 */
class BackupRestorer
{
    /** Champs recopies pour reinscrire la sauvegarde de securite si le dump restaure l'a effacee de la table. */
    private const RECORD_FIELDS = ['status', 'scope', 'automatic', 'requested_by', 'directory', 'db_size', 'files_size', 'started_at', 'finished_at'];

    public function __construct(private readonly BackupService $backups) {}

    /** @return Backup la sauvegarde de securite faite juste avant la restauration */
    public function restore(Backup $backup): Backup
    {
        $this->assertRestorable($backup);
        $this->verify($backup);

        // Site arrete d'abord : l'instantane de securite et la restauration portent sur un etat qui ne bouge plus.
        // Si la mise en maintenance echoue, rien n'est encore cree : aucune ligne "Running" ne reste coincee.
        $entered = $this->enterMaintenance();

        try {
            return $this->restoreWhileDown($backup);
        } finally {
            if ($entered) {
                $this->leaveMaintenance();
            }
        }
    }

    private function restoreWhileDown(Backup $backup): Backup
    {
        $safety = Backup::create(['status' => BackupStatus::Running, 'scope' => BackupScope::All, 'automatic' => false, 'started_at' => now()]);
        $imported = false;

        try {
            $this->snapshot($safety);

            if ($backup->scope->includesDatabase()) {
                $this->importDatabase($backup);
                $imported = true;
            }

            if ($backup->scope->includesFiles()) {
                $this->extractFiles($backup);
            }

            // SiteSetting::current() et d'autres reglages sont en cache : sans cela, le site garde l'etat d'avant.
            Artisan::call('cache:clear');
        } finally {
            if ($imported) {
                $this->repairRestoredRecords($backup);
            }

            $safety = $this->keepRecord($safety);

            if ($imported) {
                $this->adoptOrphanDirectories();
            }
        }

        return $safety;
    }

    private function assertRestorable(Backup $backup): void
    {
        if ($backup->status !== BackupStatus::Done) {
            throw new RuntimeException('Sauvegarde non terminee (statut : '.$backup->status->value.').');
        }

        if ($backup->directory === null || ! preg_match(Backup::DIRECTORY_PATTERN, $backup->directory) || ! is_dir(Backup::root().'/'.$backup->directory)) {
            throw new RuntimeException('Dossier de la sauvegarde introuvable : '.($backup->directory ?? '?'));
        }

        // Une sauvegarde demandee ou en cours serait melangee a la restauration (et la table backups est remplacee).
        if (Backup::active()->exists()) {
            throw new RuntimeException('Une sauvegarde est deja en cours ou demandee : attendre sa fin avant de restaurer.');
        }
    }

    /** Controle les fichiers de la sauvegarde sans rien modifier. */
    private function verify(Backup $backup): void
    {
        if ($backup->scope->includesDatabase()) {
            $this->verifyDatabase($backup->filePath(BackupService::DATABASE_FILE));
        }

        if ($backup->scope->includesFiles()) {
            $this->verifyArchive($backup->filePath(BackupService::STORAGE_FILE));
        }
    }

    private function verifyDatabase(string $file): void
    {
        $gz = is_file($file) ? @gzopen($file, 'rb') : false;

        if ($gz === false) {
            throw new RuntimeException('Sauvegarde inutilisable : dump de la base absent ou illisible.');
        }

        $size = 0;
        $tail = '';

        while (! gzeof($gz)) {
            $chunk = gzread($gz, 1 << 20);

            if ($chunk === false || $chunk === '') {
                break;
            }

            $size += strlen($chunk);
            $tail = substr($tail.$chunk, -1024);
        }

        $complete = gzeof($gz);
        gzclose($gz);

        if (! $complete || $size === 0) {
            throw new RuntimeException('Sauvegarde inutilisable : dump de la base vide ou corrompu.');
        }

        // mysqldump termine par "-- Dump completed on ..." : son absence trahit un dump tronque.
        if (in_array($this->backups->databaseConfig()['driver'] ?? null, ['mysql', 'mariadb'], true) && ! str_contains($tail, 'Dump completed')) {
            throw new RuntimeException('Sauvegarde inutilisable : dump de la base incomplet (ligne "Dump completed" absente).');
        }
    }

    private function verifyArchive(string $file): void
    {
        if (! is_file($file)) {
            throw new RuntimeException('Sauvegarde inutilisable : archive des fichiers absente.');
        }

        $this->tar(['-tzf', basename($file)], dirname($file), 'archive des fichiers illisible', 'Sauvegarde inutilisable');
    }

    /** Sauvegarde complete de l'etat actuel ; sans elle, rien n'est modifie. Sans purge : elle ne doit pas supprimer la cible. */
    private function snapshot(Backup $safety): void
    {
        try {
            $this->backups->run($safety, prune: false);
        } catch (Throwable $e) {
            $safety->update(['status' => BackupStatus::Failed, 'finished_at' => now(), 'error' => Str::limit($e->getMessage(), 500)]);

            throw new RuntimeException('Sauvegarde de securite impossible, restauration annulee : '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * Le dump a ete pris PENDANT la sauvegarde restauree : dans la table qu'il ramene, sa ligne est "running" (sans
     * dossier ni taille) et d'autres demandes peuvent etre "pending". Aucun traitement ne tourne reellement (site en
     * maintenance, aucune sauvegarde active au depart) : on cloture ces lignes, puis on rend a la sauvegarde restauree
     * son etat connu avant l'import. Sans cela elle bloquerait toute nouvelle sauvegarde, puis passerait en echec.
     */
    private function repairRestoredRecords(Backup $source): void
    {
        try {
            Backup::active()->update(['status' => BackupStatus::Failed->value, 'finished_at' => now(), 'error' => 'Interrompue : ligne ramenee par une restauration.']);

            $attributes = $source->only(self::RECORD_FIELDS) + ['error' => null];
            $row = Backup::find($source->getKey());

            if ($row === null) {
                Backup::create($attributes);
            } else {
                $row->update($attributes);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Le dump restaure remplace la table backups : la ligne de la sauvegarde de securite (posterieure au dump)
     * disparait alors que son dossier existe. On la reinscrit pour qu'elle reste visible et telechargeable.
     */
    private function keepRecord(Backup $safety): Backup
    {
        try {
            if ($safety->directory !== null && Backup::where('directory', $safety->directory)->doesntExist()) {
                return Backup::create($safety->only(self::RECORD_FIELDS));
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $safety;
    }

    /**
     * Les sauvegardes faites APRES celle qu'on restaure n'existent pas dans la table ramenee par le dump : leurs dossiers
     * restent sur le disque, invisibles et jamais purges (prune() ne connait que les lignes). Tout dossier de sauvegarde
     * sans ligne est reinscrit ; le scope se deduit des fichiers presents, les tailles et les dates du disque.
     */
    private function adoptOrphanDirectories(): void
    {
        try {
            if (! is_dir(Backup::root())) {
                return;
            }

            $known = Backup::whereNotNull('directory')->pluck('directory')->all();

            foreach (File::directories(Backup::root()) as $path) {
                $name = basename($path);
                $database = $path.'/'.BackupService::DATABASE_FILE;
                $files = $path.'/'.BackupService::STORAGE_FILE;
                $hasDatabase = is_file($database);
                $hasFiles = is_file($files);

                if (! preg_match(Backup::DIRECTORY_PATTERN, $name) || in_array($name, $known, true) || (! $hasDatabase && ! $hasFiles)) {
                    continue;
                }

                $mtime = max($hasDatabase ? (int) filemtime($database) : 0, $hasFiles ? (int) filemtime($files) : 0);

                Backup::create([
                    'status' => BackupStatus::Done,
                    'scope' => $hasDatabase && $hasFiles ? BackupScope::All : ($hasDatabase ? BackupScope::Database : BackupScope::Files),
                    'automatic' => false,
                    'directory' => $name,
                    'db_size' => $hasDatabase ? filesize($database) : null,
                    'files_size' => $hasFiles ? filesize($files) : null,
                    'started_at' => Carbon::createFromFormat('Ymd-His', $name),
                    'finished_at' => Carbon::createFromTimestamp($mtime),
                ]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function importDatabase(Backup $backup): void
    {
        $config = $this->backups->databaseConfig();
        $file = $backup->filePath(BackupService::DATABASE_FILE);

        match ($config['driver'] ?? null) {
            'mysql', 'mariadb' => $this->importMysql($config, $file),
            'sqlite' => $this->importSqlite((string) $config['database'], $file),
            default => throw new RuntimeException('Pilote de base non pris en charge pour la restauration : '.($config['driver'] ?? '?')),
        };
    }

    /** @param  array<string, mixed>  $config */
    private function importMysql(array $config, string $file): void
    {
        // Mot de passe par l'environnement du processus uniquement ; dump decompresse en flux (jamais entier en memoire).
        $process = new Process($this->mysqlCommand($config), null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')], null, (float) config('backup.timeout'));
        $process->setInput($this->readGzip($file));
        $process->run();

        if (! $process->isSuccessful()) {
            $binary = (string) config('backup.mysql_binary', 'mysql');

            throw new RuntimeException('Import de la base impossible : '.trim($process->getErrorOutput())." (binaire utilis\u{e9} : {$binary} ; r\u{e9}glage BACKUP_MYSQL_BINARY du .env)");
        }
    }

    /**
     * Ligne de commande du client mysql. Le mot de passe n'en fait jamais partie (variable MYSQL_PWD).
     *
     * @param  array<string, mixed>  $config
     * @return array<int, string>
     */
    protected function mysqlCommand(array $config): array
    {
        return [
            (string) config('backup.mysql_binary', 'mysql'),
            '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'], (string) $config['database'],
        ];
    }

    private function importSqlite(string $path, string $file): void
    {
        $temp = $path.'.restore';
        $out = fopen($temp, 'wb');

        if ($out === false) {
            throw new RuntimeException("Ecriture impossible : {$temp}");
        }

        foreach ($this->readGzip($file) as $chunk) {
            fwrite($out, $chunk);
        }

        fclose($out);

        if (! @rename($temp, $path)) {
            @unlink($temp);

            throw new RuntimeException("Remplacement impossible : {$path}");
        }
    }

    protected function extractFiles(Backup $backup): void
    {
        $file = $backup->filePath(BackupService::STORAGE_FILE);
        $parent = dirname(rtrim((string) config('backup.storage_path'), '/\\'));
        $input = fopen($file, 'rb');

        if ($input === false) {
            throw new RuntimeException("Restauration : archive des fichiers illisible : {$file}");
        }

        // L'archive contient le dossier "app/" : elle s'extrait dans le parent de storage/app. Aucun chemin absolu dans les
        // arguments : archive lue sur l'entree standard, dossier cible = repertoire de travail du processus (le tar GNU de
        // Git for Windows, utilise par le hook pre-push, refuse "-C C:\...\tmp/..." : "Cannot open").
        try {
            $this->tar(['-xzf', '-'], $parent, 'extraction des fichiers impossible', 'Restauration', $input);
        } finally {
            fclose($input);
        }
    }

    /**
     * @param  array<int, string>  $arguments
     * @param  resource|null  $input  contenu envoye sur l'entree standard de tar
     */
    private function tar(array $arguments, string $cwd, string $failure, string $prefix, $input = null): void
    {
        $process = new Process(['tar', ...$arguments], $cwd, null, $input, (float) config('backup.timeout'));
        // Le listing d'une grosse archive ne doit pas s'accumuler en memoire.
        $process->run(function () use ($process): void {
            $process->clearOutput();
        });

        if (! $process->isSuccessful()) {
            throw new RuntimeException("{$prefix} : {$failure} : ".trim($process->getErrorOutput()));
        }
    }

    /** @return Generator<int, string> */
    private function readGzip(string $file): Generator
    {
        $gz = gzopen($file, 'rb');

        if ($gz === false) {
            throw new RuntimeException("Lecture impossible : {$file}");
        }

        try {
            while (! gzeof($gz)) {
                $chunk = gzread($gz, 1 << 20);

                if ($chunk === false || $chunk === '') {
                    break;
                }

                yield $chunk;
            }
        } finally {
            gzclose($gz);
        }
    }

    /** @return bool vrai si CE traitement a mis le site en maintenance (et doit donc le remettre en service) */
    protected function enterMaintenance(): bool
    {
        if (app()->isDownForMaintenance()) {
            return false;
        }

        Artisan::call('down');

        return true;
    }

    protected function leaveMaintenance(): void
    {
        Artisan::call('up');
    }
}
