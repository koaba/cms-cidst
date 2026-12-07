<?php

namespace App\Services\Backup;

use App\Enums\BackupScope;
use App\Enums\BackupStatus;
use App\Models\Backup;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Fabrique une sauvegarde (base et/ou storage/app, selon son type) dans <backup.path>/AAAAMMJJ-HHMMSS/.
 * Meme format que scripts/install-serveur.sh : base.sql.gz et storage-app.tgz, droits 700/600.
 */
class BackupService
{
    public const DATABASE_FILE = 'base.sql.gz';

    public const STORAGE_FILE = 'storage-app.tgz';

    public function __construct(private readonly BackupSettings $settings) {}

    /** $prune = false : la sauvegarde de securite d'une restauration ne doit pas purger celle qu'on restaure. */
    public function run(Backup $backup, bool $prune = true): void
    {
        $name = now()->format('Ymd-His');
        $dir = Backup::root().'/'.$name;

        File::ensureDirectoryExists(Backup::root(), 0700);
        File::ensureDirectoryExists($dir, 0700);

        $result = ['status' => BackupStatus::Done, 'directory' => $name, 'error' => null];

        try {
            if ($backup->scope->includesDatabase()) {
                $this->dumpDatabase($dir.'/'.self::DATABASE_FILE);
                $result['db_size'] = $this->seal($dir.'/'.self::DATABASE_FILE);
            }

            if ($backup->scope->includesFiles()) {
                $this->archiveStorage($dir.'/'.self::STORAGE_FILE);
                $result['files_size'] = $this->seal($dir.'/'.self::STORAGE_FILE);
            }
        } catch (\Throwable $e) {
            File::deleteDirectory($dir);

            throw $e;
        }

        // La fin est datee APRES le travail (une archive de plusieurs centaines de Mo prend des minutes).
        $backup->update($result + ['finished_at' => now()]);

        if ($prune) {
            $this->prune();
        }
    }

    /** Ne garde que les N dernieres sauvegardes terminees de CHAQUE type, et les echecs recents. */
    public function prune(): void
    {
        $keep = $this->settings->keep();

        foreach (BackupScope::cases() as $scope) {
            $kept = Backup::done()->where('scope', $scope->value)->latest('id')->limit($keep)->pluck('id');

            Backup::done()->where('scope', $scope->value)->whereNotIn('id', $kept)->get()->each->delete();
        }

        Backup::where('status', BackupStatus::Failed->value)->where('created_at', '<', now()->subDays(30))->get()->each->delete();
    }

    private function seal(string $file): int
    {
        @chmod($file, 0600);

        return (int) filesize($file);
    }

    /**
     * Configuration de la connexion sauvegardee (backup.connection, sinon la connexion par defaut).
     *
     * @return array<string, mixed>
     */
    public function databaseConfig(): array
    {
        $name = (string) (config('backup.connection') ?? config('database.default'));

        return (array) config("database.connections.{$name}");
    }

    private function dumpDatabase(string $target): void
    {
        $config = $this->databaseConfig();

        match ($config['driver'] ?? null) {
            'mysql', 'mariadb' => $this->dumpMysql($config, $target),
            'sqlite' => $this->dumpSqlite((string) $config['database'], $target),
            default => throw new RuntimeException('Pilote de base non pris en charge pour la sauvegarde : '.($config['driver'] ?? '?')),
        };
    }

    /** @param  array<string, mixed>  $config */
    private function dumpMysql(array $config, string $target): void
    {
        $gz = gzopen($target, 'wb9');

        // Le mot de passe passe par l'environnement du processus, jamais dans la ligne de commande.
        $process = new Process(
            $this->mysqldumpCommand($config),
            null,
            ['MYSQL_PWD' => (string) $config['password']],
            null,
            (float) config('backup.timeout'),
        );

        // Ecriture au fil de l'eau : un dump volumineux ne passe jamais entier en memoire.
        $process->run(function (string $type, string $buffer) use ($gz, $process): void {
            if ($type === Process::OUT) {
                gzwrite($gz, $buffer);
                $process->clearOutput();
            }
        });
        gzclose($gz);

        if (! $process->isSuccessful()) {
            $binary = (string) config('backup.mysqldump_binary', 'mysqldump');

            throw new RuntimeException("mysqldump a \u{e9}chou\u{e9} : ".trim($process->getErrorOutput())." (binaire utilis\u{e9} : {$binary} ; r\u{e9}glage BACKUP_MYSQLDUMP_BINARY du .env)");
        }
    }

    /**
     * Ligne de commande de mysqldump. Le mot de passe n'en fait jamais partie (variable MYSQL_PWD).
     *
     * @param  array<string, mixed>  $config
     * @return array<int, string>
     */
    protected function mysqldumpCommand(array $config): array
    {
        return [
            (string) config('backup.mysqldump_binary', 'mysqldump'),
            '--single-transaction', '--routines', '--no-tablespaces',
            '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'], (string) $config['database'],
        ];
    }

    private function dumpSqlite(string $path, string $target): void
    {
        $in = @fopen($path, 'rb');

        if ($in === false) {
            throw new RuntimeException("Fichier SQLite introuvable : {$path}");
        }

        $gz = gzopen($target, 'wb9');

        while (! feof($in)) {
            gzwrite($gz, (string) fread($in, 1 << 20));
        }

        gzclose($gz);
        fclose($in);
    }

    private function archiveStorage(string $target): void
    {
        $source = rtrim((string) config('backup.storage_path'), '/\\');

        // Chemin relatif depuis le dossier cible : un chemin C:\... serait pris pour un hote distant par un tar GNU (Git Bash sous Windows).
        $process = new Process(['tar', '-czf', basename($target), '-C', dirname($source), basename($source)], dirname($target), null, null, (float) config('backup.timeout'));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Archive des fichiers impossible : '.trim($process->getErrorOutput()));
        }
    }
}
