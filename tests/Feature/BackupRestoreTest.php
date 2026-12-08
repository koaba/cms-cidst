<?php

use App\Console\Commands\RestoreBackup;
use App\Enums\BackupScope;
use App\Enums\BackupStatus;
use App\Models\Backup;
use App\Services\Backup\BackupRestorer;
use App\Services\Backup\BackupService;
use App\Services\Backup\BackupSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
 * Restauration assistee (commande backup:restore). SQLite + dossiers temporaires, jamais de vrai MySQL :
 * le binaire mysql et mysqldump sont remplaces par des scripts PHP (PHP_BINARY, portable Windows).
 * La mise en maintenance est remplacee par un journal d'evenements (pas de fichier "down" partage entre
 * les processus de la suite parallele). Fonctions globales : prefixe bkr.
 */

/** Faux mysqldump : produit un dump complet (ligne "Dump completed" comprise). */
class BkrDumpService extends BackupService
{
    protected function mysqldumpCommand(array $config): array
    {
        return [PHP_BINARY, '-r', 'echo "-- dump\n-- Dump completed on 2026-12-07\n";'];
    }
}

/** Restaurateur de test : faux client mysql, maintenance journalisee, effacement optionnel de la table backups. */
class BkrRestorer extends BackupRestorer
{
    /** @var list<string> */
    public array $events = [];

    public function __construct(BackupService $backups, public string $imported = '', public bool $fail = false, public bool $wipe = false, public bool $stale = false)
    {
        parent::__construct($backups);
    }

    protected function mysqlCommand(array $config): array
    {
        $code = $this->fail
            ? 'stream_get_contents(STDIN); fwrite(STDERR, "boom"); exit(1);'
            : 'file_put_contents('.var_export($this->imported, true).', stream_get_contents(STDIN));';

        return [PHP_BINARY, '-r', $code];
    }

    protected function importDatabase(Backup $backup): void
    {
        parent::importDatabase($backup);

        if ($this->stale) {
            // Etat reel d'un dump MySQL : pris PENDANT la sauvegarde, sa ligne est "running", sans dossier ni taille ;
            // une demande encore "pending" peut aussi y figurer.
            DB::table('backups')->where('id', $backup->id)->update(['status' => 'running', 'directory' => null, 'db_size' => null, 'files_size' => null, 'finished_at' => null]);
            DB::table('backups')->insert(['status' => 'pending', 'scope' => 'database', 'created_at' => now(), 'updated_at' => now()]);
        }

        if ($this->wipe) {
            // Simule la table backups ramenee a l'etat de la sauvegarde restauree (sans evenement : les dossiers restent).
            DB::table('backups')->where('directory', '!=', $backup->directory)->delete();
        }
    }

    protected function enterMaintenance(): bool
    {
        $this->events[] = 'down';

        return true;
    }

    protected function leaveMaintenance(): void
    {
        $this->events[] = 'up';
    }
}

/** Restaurateur dont la mise en maintenance echoue (artisan down impossible : droits, disque plein). */
class BkrBrokenMaintenance extends BackupRestorer
{
    protected function enterMaintenance(): bool
    {
        throw new RuntimeException('down impossible');
    }
}

function bkrSandbox(): string
{
    $root = sys_get_temp_dir().'/bkr-'.uniqid();
    File::ensureDirectoryExists($root.'/src/app');
    file_put_contents($root.'/src/app/image.txt', 'contenu de test');
    file_put_contents($root.'/db.sqlite', 'faux sqlite');

    config([
        'backup.path' => $root.'/out',
        'backup.storage_path' => $root.'/src/app',
        'backup.connection' => 'bkr',
        'database.connections.bkr' => ['driver' => 'sqlite', 'database' => $root.'/db.sqlite'],
    ]);

    return $root;
}

/** Bascule la connexion sauvegardee sur un MySQL factice. */
function bkrUseMysql(): void
{
    config([
        'backup.connection' => 'bkrmy',
        'database.connections.bkrmy' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '3306', 'username' => 'u', 'password' => 'secret', 'database' => 'd'],
    ]);
}

/** Branche le restaurateur de test (et, pour MySQL, le faux mysqldump) dans le conteneur. */
function bkrBind(bool $mysql = false, bool $fail = false, bool $wipe = false, bool $stale = false): BkrRestorer
{
    $service = $mysql ? new BkrDumpService(app(BackupSettings::class)) : app(BackupService::class);
    $imported = config('backup.path').'-imported.sql';

    if ($mysql) {
        bkrUseMysql();
        app()->instance(BackupService::class, $service);
    }

    $restorer = new BkrRestorer($service, $imported, $fail, $wipe, $stale);
    app()->instance(BackupRestorer::class, $restorer);

    return $restorer;
}

/** Cree une vraie sauvegarde (backup:process) puis avance l'horloge : la sauvegarde de securite aura un autre dossier. */
function bkrCreate(object $test, BackupScope $scope = BackupScope::All): Backup
{
    $backup = Backup::create(['status' => BackupStatus::Pending, 'scope' => $scope]);
    $test->artisan('backup:process')->assertSuccessful();
    $test->travelTo(now()->addHour());

    return $backup->refresh();
}

/** Sauvegarde terminee fabriquee a la main : contenu du dump et de l'archive au choix. */
function bkrManual(string $dir, BackupScope $scope, ?string $dump = null, ?string $archive = null): Backup
{
    File::ensureDirectoryExists(Backup::root().'/'.$dir);

    if ($dump !== null) {
        file_put_contents(Backup::root().'/'.$dir.'/'.BackupService::DATABASE_FILE, gzencode($dump));
    }

    if ($archive !== null) {
        file_put_contents(Backup::root().'/'.$dir.'/'.BackupService::STORAGE_FILE, $archive);
    }

    return Backup::forceCreate(['status' => BackupStatus::Done, 'scope' => $scope, 'directory' => $dir]);
}

/** Lance la restauration et, en cas d'echec, affiche la sortie reelle de la commande (pas seulement le code 1). */
function bkrRestore(object $test, string $reference): void
{
    $code = Artisan::call('backup:restore', ['sauvegarde' => $reference, '--force' => true]);

    $test->assertSame(0, $code, 'backup:restore a echoue : '.Artisan::output());
}

beforeEach(fn () => $this->bkrRoot = bkrSandbox());
afterEach(fn () => File::deleteDirectory($this->bkrRoot));

it('restaure la base et les fichiers de la meme sauvegarde', function () {
    $restorer = bkrBind();
    $backup = bkrCreate($this);
    file_put_contents($this->bkrRoot.'/db.sqlite', 'base modifiee');
    file_put_contents($this->bkrRoot.'/src/app/image.txt', 'fichier modifie');

    bkrRestore($this, (string) $backup->id);

    expect(file_get_contents($this->bkrRoot.'/db.sqlite'))->toBe('faux sqlite')
        ->and(file_get_contents($this->bkrRoot.'/src/app/image.txt'))->toBe('contenu de test')
        ->and($restorer->events)->toBe(['down', 'up']);
});

it('accepte le nom du dossier a la place de l id', function () {
    bkrBind();
    $backup = bkrCreate($this);
    file_put_contents($this->bkrRoot.'/db.sqlite', 'base modifiee');

    bkrRestore($this, $backup->directory);

    expect(file_get_contents($this->bkrRoot.'/db.sqlite'))->toBe('faux sqlite');
});

it('ne restaure que la base pour une sauvegarde de la base seule', function () {
    bkrBind();
    $backup = bkrCreate($this, BackupScope::Database);
    file_put_contents($this->bkrRoot.'/db.sqlite', 'base modifiee');
    file_put_contents($this->bkrRoot.'/src/app/image.txt', 'fichier modifie');

    bkrRestore($this, (string) $backup->id);

    expect(file_get_contents($this->bkrRoot.'/db.sqlite'))->toBe('faux sqlite')
        ->and(file_get_contents($this->bkrRoot.'/src/app/image.txt'))->toBe('fichier modifie');
});

it('demande confirmation sans --force et ne touche a rien si on refuse', function () {
    $restorer = bkrBind();
    $backup = bkrCreate($this);
    file_put_contents($this->bkrRoot.'/db.sqlite', 'base modifiee');

    $this->artisan('backup:restore', ['sauvegarde' => (string) $backup->id])
        ->expectsConfirmation(RestoreBackup::QUESTION, 'no')
        ->assertFailed();

    expect(file_get_contents($this->bkrRoot.'/db.sqlite'))->toBe('base modifiee')
        ->and($restorer->events)->toBe([])
        ->and(Backup::count())->toBe(1);
});

it('refuse une sauvegarde inconnue', function () {
    bkrBind();

    $this->artisan('backup:restore', ['sauvegarde' => '999', '--force' => true])
        ->expectsOutputToContain('introuvable')
        ->assertFailed();
});

it('refuse une sauvegarde qui n est pas terminee', function () {
    bkrBind();
    $backup = Backup::forceCreate(['status' => BackupStatus::Failed, 'scope' => BackupScope::All, 'directory' => '20261201-120000']);

    $this->artisan('backup:restore', ['sauvegarde' => (string) $backup->id, '--force' => true])
        ->expectsOutputToContain('terminee')
        ->assertFailed();
});

it('refuse tant qu une autre sauvegarde est en cours', function () {
    $restorer = bkrBind();
    $backup = bkrCreate($this);
    Backup::create(['status' => BackupStatus::Running, 'scope' => BackupScope::All]);

    $this->artisan('backup:restore', ['sauvegarde' => (string) $backup->id, '--force' => true])
        ->expectsOutputToContain('en cours')
        ->assertFailed();

    expect($restorer->events)->toBe([])
        ->and(Backup::count())->toBe(2);
});

it('ne touche a rien si le dump MySQL est incomplet', function () {
    $restorer = bkrBind(mysql: true);
    $backup = bkrManual('20261201-120000', BackupScope::Database, "-- debut du dump\nINSERT INTO t VALUES (1);");

    $this->artisan('backup:restore', ['sauvegarde' => (string) $backup->id, '--force' => true])
        ->expectsOutputToContain('incomplet')
        ->assertFailed();

    expect(file_exists($restorer->imported))->toBeFalse()
        ->and($restorer->events)->toBe([])
        ->and(Backup::count())->toBe(1);
});

it('ne touche a rien si l archive des fichiers est illisible', function () {
    $restorer = bkrBind();
    $backup = bkrManual('20261201-120000', BackupScope::Files, null, 'ceci n est pas une archive');
    file_put_contents($this->bkrRoot.'/src/app/image.txt', 'fichier modifie');

    $this->artisan('backup:restore', ['sauvegarde' => (string) $backup->id, '--force' => true])
        ->expectsOutputToContain('archive')
        ->assertFailed();

    expect(file_get_contents($this->bkrRoot.'/src/app/image.txt'))->toBe('fichier modifie')
        ->and($restorer->events)->toBe([])
        ->and(Backup::count())->toBe(1);
});

it('importe le dump MySQL apres une sauvegarde de securite de l etat actuel', function () {
    $restorer = bkrBind(mysql: true);
    $backup = bkrCreate($this);
    file_put_contents($this->bkrRoot.'/src/app/image.txt', 'fichier modifie');

    bkrRestore($this, (string) $backup->id);

    $safety = Backup::where('id', '!=', $backup->id)->sole();

    expect(file_get_contents($restorer->imported))->toContain('Dump completed')
        ->and(file_get_contents($this->bkrRoot.'/src/app/image.txt'))->toBe('contenu de test')
        ->and($safety->status)->toBe(BackupStatus::Done)
        ->and($safety->scope)->toBe(BackupScope::All)
        ->and(file_exists($safety->filePath(BackupService::DATABASE_FILE)))->toBeTrue()
        ->and($restorer->events)->toBe(['down', 'up']);
});

it('remet le site en service et garde les fichiers intacts si l import echoue', function () {
    $restorer = bkrBind(mysql: true, fail: true);
    $backup = bkrCreate($this);
    file_put_contents($this->bkrRoot.'/src/app/image.txt', 'fichier modifie');

    $this->artisan('backup:restore', ['sauvegarde' => (string) $backup->id, '--force' => true])
        ->expectsOutputToContain('boom')
        ->assertFailed();

    expect($restorer->events)->toBe(['down', 'up'])
        ->and(file_get_contents($this->bkrRoot.'/src/app/image.txt'))->toBe('fichier modifie')
        ->and(Backup::where('status', BackupStatus::Done->value)->count())->toBe(2);
});

it('annule la restauration si la sauvegarde de securite echoue', function () {
    config(['backup.mysqldump_binary' => '/introuvable/mysqldump']);
    $restorer = bkrBind();
    bkrUseMysql();
    $backup = bkrManual('20261201-120000', BackupScope::Database, "-- dump\n-- Dump completed on 2026-12-07\n");

    $this->artisan('backup:restore', ['sauvegarde' => (string) $backup->id, '--force' => true])
        ->expectsOutputToContain('securite')
        ->assertFailed();

    // Le site s'arrete d'abord (etat fige pour l'instantane) puis redemarre : jamais laisse en maintenance.
    expect(file_exists($restorer->imported))->toBeFalse()
        ->and($restorer->events)->toBe(['down', 'up'])
        ->and(Backup::where('status', BackupStatus::Failed->value)->count())->toBe(1);
});

it('ne laisse pas la sauvegarde de securite supprimer la sauvegarde restauree', function () {
    config(['backup.keep' => 1]);
    bkrBind();
    $backup = bkrCreate($this);

    bkrRestore($this, (string) $backup->id);

    expect(Backup::find($backup->id))->not->toBeNull()
        ->and(is_dir(Backup::root().'/'.$backup->directory))->toBeTrue();
});

it('reenregistre la sauvegarde de securite quand la base restauree l a effacee', function () {
    bkrBind(mysql: true, wipe: true);
    $backup = bkrCreate($this);

    bkrRestore($this, (string) $backup->id);

    $safety = Backup::where('directory', '!=', $backup->directory)->sole();

    expect($safety->status)->toBe(BackupStatus::Done)
        ->and(is_dir(Backup::root().'/'.$safety->directory))->toBeTrue()
        ->and(Backup::count())->toBe(2);
});

it('ne laisse aucune sauvegarde en cours si la mise en maintenance echoue', function () {
    app()->instance(BackupRestorer::class, new BkrBrokenMaintenance(app(BackupService::class)));
    $backup = bkrManual('20261201-120000', BackupScope::Database, "-- dump\n");

    $this->artisan('backup:restore', ['sauvegarde' => (string) $backup->id, '--force' => true])
        ->expectsOutputToContain('down impossible')
        ->assertFailed();

    // Une ligne restee "Running" bloquerait ensuite toute sauvegarde et toute restauration (Backup::active()).
    expect(Backup::active()->exists())->toBeFalse()
        ->and(Backup::count())->toBe(1);
});

it('repare la ligne de la sauvegarde restauree et cloture les lignes en cours venues du dump', function () {
    bkrBind(stale: true);
    $backup = bkrCreate($this);

    bkrRestore($this, (string) $backup->id);

    $row = Backup::find($backup->id);

    // Sans cela, la sauvegarde restauree reste "en cours" : elle bloque toute nouvelle sauvegarde puis passe en echec.
    expect($row->status)->toBe(BackupStatus::Done)
        ->and($row->directory)->toBe($backup->directory)
        ->and($row->db_size)->toBe($backup->db_size)
        ->and($row->files_size)->toBe($backup->files_size)
        ->and(Backup::active()->exists())->toBeFalse()
        ->and(Backup::where('scope', BackupScope::Database->value)->where('status', BackupStatus::Failed->value)->count())->toBe(1);
});

it('reinscrit les sauvegardes posterieures dont la restauration a efface la ligne', function () {
    bkrBind(mysql: true, wipe: true);
    $first = bkrCreate($this);
    $later = bkrCreate($this);

    bkrRestore($this, (string) $first->id);

    // La table restauree est celle du dump : sans reinscription, le dossier de la sauvegarde posterieure reste sur le
    // disque, invisible et jamais purge.
    $row = Backup::where('directory', $later->directory)->first();

    expect($row)->not->toBeNull()
        ->and($row->status)->toBe(BackupStatus::Done)
        ->and($row->scope)->toBe(BackupScope::All)
        ->and($row->db_size)->toBe($later->db_size)
        ->and($row->files_size)->toBe($later->files_size)
        ->and(Backup::count())->toBe(3);
});
