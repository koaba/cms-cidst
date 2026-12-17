<?php

use App\Enums\BackupScope;
use App\Enums\BackupStatus;
use App\Models\Backup;
use App\Services\Backup\BackupService;
use App\Services\Backup\BackupSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/**
 * Isole une sauvegarde dans un dossier temporaire : base SQLite fichier + faux storage/app.
 * (Fonctions globales : prefixe bk.)
 */
function bkSandbox(): string
{
    $root = sys_get_temp_dir().'/bk-'.uniqid();
    File::ensureDirectoryExists($root.'/src/app');
    file_put_contents($root.'/src/app/image.txt', 'contenu de test');
    file_put_contents($root.'/db.sqlite', 'faux sqlite');

    config([
        'backup.path' => $root.'/out',
        'backup.storage_path' => $root.'/src/app',
        'backup.connection' => 'bk',
        'database.connections.bk' => ['driver' => 'sqlite', 'database' => $root.'/db.sqlite'],
    ]);

    return $root;
}

function bkDone(string $dir, int $id): Backup
{
    File::ensureDirectoryExists(Backup::root().'/'.$dir);
    file_put_contents(Backup::root().'/'.$dir.'/base.sql.gz', 'a');
    file_put_contents(Backup::root().'/'.$dir.'/storage-app.tgz', 'b');

    return Backup::forceCreate(['id' => $id, 'status' => BackupStatus::Done, 'directory' => $dir]);
}

beforeEach(fn () => $this->bkRoot = bkSandbox());
afterEach(fn () => File::deleteDirectory($this->bkRoot));

it('reserve les sauvegardes au Super Admin', function () {
    $this->get(route('admin.backups.index'))->assertRedirect(route('login'));
    $this->actingAs(publicationUser())->get(route('admin.backups.index'))->assertForbidden();
    $this->actingAs(publicationUser())->post(route('admin.backups.store'))->assertForbidden();
    $this->actingAs(adminUser())->get(route('admin.backups.index'))->assertOk()->assertSee('Sauvegarder maintenant');
});

it('enregistre une demande puis refuse un doublon', function () {
    $admin = adminUser();

    $this->actingAs($admin)->post(route('admin.backups.store'))->assertSessionHas('success');
    $this->actingAs($admin)->post(route('admin.backups.store'))->assertSessionHas('error');

    expect(Backup::count())->toBe(1)
        ->and(Backup::first()->status)->toBe(BackupStatus::Pending)
        ->and(Backup::first()->requested_by)->toBe($admin->id);
});

it('traite la demande : base et fichiers archives, droits restreints', function () {
    $backup = Backup::create(['status' => BackupStatus::Pending]);

    $this->artisan('backup:process')->assertSuccessful();

    $backup->refresh();
    $base = $backup->filePath(BackupService::DATABASE_FILE);
    $files = $backup->filePath(BackupService::STORAGE_FILE);

    expect($backup->status)->toBe(BackupStatus::Done)
        ->and($backup->directory)->toMatch(Backup::DIRECTORY_PATTERN)
        ->and(gzdecode(file_get_contents($base)))->toBe('faux sqlite')
        ->and($backup->db_size)->toBe(filesize($base))
        ->and($backup->files_size)->toBe(filesize($files));

    $listing = gzdecode((string) file_get_contents($files));
    expect($listing)->toContain('app/image.txt');
});

it('restreint les droits des fichiers de sauvegarde (600)', function () {
    $backup = Backup::create(['status' => BackupStatus::Pending]);

    $this->artisan('backup:process')->assertSuccessful();

    $backup->refresh();

    expect(substr(sprintf('%o', fileperms($backup->filePath(BackupService::DATABASE_FILE))), -3))->toBe('600');
})->skip(PHP_OS_FAMILY === 'Windows', 'Droits Unix non applicables sous Windows.');

it('ne fait rien sans demande en attente', function () {
    $this->artisan('backup:process')->assertSuccessful();

    expect(Backup::count())->toBe(0)->and(is_dir(Backup::root()))->toBeFalse();
});

it('marque la sauvegarde en echec et ne laisse aucun dossier', function () {
    config(['database.connections.bk' => ['driver' => 'pgsql']]);
    $backup = Backup::create(['status' => BackupStatus::Pending]);

    $this->artisan('backup:process')->assertFailed();

    $backup->refresh();
    expect($backup->status)->toBe(BackupStatus::Failed)
        ->and($backup->error)->toContain('pgsql')
        ->and(glob(Backup::root().'/*'))->toBe([]);
});

it('declare en echec une sauvegarde bloquee depuis trop longtemps', function () {
    $stale = Backup::create(['status' => BackupStatus::Running, 'started_at' => now()->subHours(3)]);
    $recent = Backup::create(['status' => BackupStatus::Running, 'started_at' => now()->subMinutes(5)]);

    $this->artisan('backup:process')->assertSuccessful();

    expect($stale->refresh()->status)->toBe(BackupStatus::Failed)
        ->and($recent->refresh()->status)->toBe(BackupStatus::Running);
});

it('ne conserve que les N dernieres sauvegardes terminees', function () {
    config(['backup.keep' => 2]);
    bkDone('20260101-000001', 1);
    bkDone('20260101-000002', 2);
    bkDone('20260101-000003', 3);

    app(BackupService::class)->prune();

    expect(Backup::pluck('id')->all())->toBe([2, 3])
        ->and(is_dir(Backup::root().'/20260101-000001'))->toBeFalse()
        ->and(is_dir(Backup::root().'/20260101-000003'))->toBeTrue();
});

it('telecharge uniquement les fichiers de la liste blanche', function () {
    $backup = bkDone('20260101-000001', 1);
    $admin = adminUser();

    $this->actingAs($admin)->post(route('admin.backups.download', [$backup, 'database']))->assertOk()->assertDownload('cidst-20260101-000001-base.sql.gz');
    $this->actingAs($admin)->post(route('admin.backups.download', [$backup, 'files']))->assertOk();
    $this->actingAs($admin)->post('/admin/backups/1/download/..%2F..%2F.env')->assertNotFound();
    $this->actingAs($admin)->post('/admin/backups/1/download/secret')->assertNotFound();

    $backup->update(['status' => BackupStatus::Failed]);
    $this->actingAs($admin)->post(route('admin.backups.download', [$backup, 'database']))->assertNotFound();
});

it('supprime une sauvegarde et son dossier, sauf si elle est active', function () {
    $backup = bkDone('20260101-000001', 1);
    $active = Backup::create(['status' => BackupStatus::Running]);
    $admin = adminUser();

    $this->actingAs($admin)->delete(route('admin.backups.destroy', $active))->assertStatus(409);
    $this->actingAs($admin)->delete(route('admin.backups.destroy', $backup))->assertSessionHas('success');

    expect(Backup::find(1))->toBeNull()->and(is_dir(Backup::root().'/20260101-000001'))->toBeFalse();
});

it('ne supprime jamais un dossier hors du format genere', function () {
    File::ensureDirectoryExists(Backup::root().'/precieux');
    $backup = Backup::forceCreate(['status' => BackupStatus::Done, 'directory' => 'precieux']);

    $backup->delete();

    expect(is_dir(Backup::root().'/precieux'))->toBeTrue();
});

it('planifie le traitement chaque minute sans chevauchement', function () {
    expect(scheduledCron('backup:process'))->toBe('* * * * *');
});

it('ne sauvegarde que la base quand le type est base seule', function () {
    $backup = Backup::create(['status' => BackupStatus::Pending, 'scope' => BackupScope::Database]);

    $this->artisan('backup:process')->assertSuccessful();

    $backup->refresh();
    expect($backup->status)->toBe(BackupStatus::Done)
        ->and($backup->db_size)->toBeInt()
        ->and($backup->files_size)->toBeNull()
        ->and(is_file($backup->filePath(BackupService::DATABASE_FILE)))->toBeTrue()
        ->and(is_file($backup->filePath(BackupService::STORAGE_FILE)))->toBeFalse();
});

it('ne sauvegarde que les fichiers quand le type est fichiers seuls', function () {
    $backup = Backup::create(['status' => BackupStatus::Pending, 'scope' => BackupScope::Files]);

    $this->artisan('backup:process')->assertSuccessful();

    $backup->refresh();
    expect($backup->db_size)->toBeNull()
        ->and($backup->files_size)->toBeInt()
        ->and(is_file($backup->filePath(BackupService::DATABASE_FILE)))->toBeFalse()
        ->and(is_file($backup->filePath(BackupService::STORAGE_FILE)))->toBeTrue();
});

it('refuse de telecharger un fichier que la sauvegarde ne contient pas', function () {
    $backup = bkDone('20260101-000001', 1);
    $backup->update(['scope' => BackupScope::Database]);

    $this->actingAs(adminUser())->post(route('admin.backups.download', [$backup, 'database']))->assertOk();
    $this->actingAs(adminUser())->post(route('admin.backups.download', [$backup, 'files']))->assertNotFound();
});

it('applique la retention separement pour chaque type de sauvegarde', function () {
    config(['backup.keep' => 1]);
    bkDone('20260101-000001', 1)->update(['scope' => BackupScope::Database]);
    bkDone('20260101-000002', 2)->update(['scope' => BackupScope::Database]);
    bkDone('20260101-000003', 3);

    app(BackupService::class)->prune();

    expect(Backup::pluck('id')->all())->toBe([2, 3]);
});

/** Connexion MySQL factice : sert a construire la commande, jamais a joindre un vrai serveur. */
function bkMysqlConfig(): array
{
    return ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '3306', 'username' => 'u', 'password' => 'secret', 'database' => 'd'];
}

/** Faux mysqldump : un script PHP qui ecrit un dump sur la sortie standard (portable, Windows compris). */
function bkFakeMysqldump(): BackupService
{
    return new class(app(BackupSettings::class)) extends BackupService
    {
        protected function mysqldumpCommand(array $config): array
        {
            return [PHP_BINARY, '-r', 'echo "-- faux dump mysql";'];
        }
    };
}

it('lance le mysqldump du reglage BACKUP_MYSQLDUMP_BINARY sans jamais exposer le mot de passe', function () {
    config(['backup.mysqldump_binary' => 'C:/laragon/bin/mysql/bin/mysqldump.exe']);

    $service = new class(app(BackupSettings::class)) extends BackupService
    {
        public function commande(array $config): array
        {
            return $this->mysqldumpCommand($config);
        }
    };
    $command = $service->commande(bkMysqlConfig());

    expect($command[0])->toBe('C:/laragon/bin/mysql/bin/mysqldump.exe')
        ->and($command)->toContain('--user=u', '--host=127.0.0.1', 'd')
        ->and(implode(' ', $command))->not->toContain('secret');
});

it('utilise mysqldump du PATH par defaut', function () {
    expect(config('backup.mysqldump_binary'))->toBe('mysqldump');
});

it('date la fin de la sauvegarde apres le travail et non a son demarrage', function () {
    config(['backup.connection' => 'bkmy', 'database.connections.bkmy' => bkMysqlConfig()]);
    app()->instance(BackupService::class, new class(app(BackupSettings::class)) extends BackupService
    {
        protected function mysqldumpCommand(array $config): array
        {
            // L'horloge avance de 5 minutes pendant le dump : la fin doit en tenir compte.
            Carbon::setTestNow(now()->addMinutes(5));

            return [PHP_BINARY, '-r', 'echo "-- faux dump mysql";'];
        }
    });
    $backup = Backup::create(['status' => BackupStatus::Pending, 'scope' => BackupScope::Database]);

    $this->artisan('backup:process')->assertSuccessful();
    Carbon::setTestNow();

    $backup->refresh();
    expect($backup->started_at->diffInSeconds($backup->finished_at))->toBeGreaterThanOrEqual(300);
});

it('archive la base MySQL avec le binaire fourni', function () {
    config(['backup.connection' => 'bkmy', 'database.connections.bkmy' => bkMysqlConfig()]);
    app()->instance(BackupService::class, bkFakeMysqldump());
    $backup = Backup::create(['status' => BackupStatus::Pending, 'scope' => BackupScope::Database]);

    $this->artisan('backup:process')->assertSuccessful();

    $backup->refresh();
    expect($backup->status)->toBe(BackupStatus::Done)
        ->and(gzdecode(file_get_contents($backup->filePath(BackupService::DATABASE_FILE))))->toBe('-- faux dump mysql');
});

it('explique quel reglage corriger quand mysqldump est introuvable', function () {
    config([
        'backup.connection' => 'bkmy',
        'database.connections.bkmy' => bkMysqlConfig(),
        'backup.mysqldump_binary' => '/introuvable/mysqldump',
    ]);
    $backup = Backup::create(['status' => BackupStatus::Pending, 'scope' => BackupScope::Database]);

    $this->artisan('backup:process')->assertFailed();

    $backup->refresh();
    expect($backup->status)->toBe(BackupStatus::Failed)
        ->and($backup->error)->toContain('/introuvable/mysqldump')
        ->and($backup->error)->toContain('BACKUP_MYSQLDUMP_BINARY')
        ->and(glob(Backup::root().'/*'))->toBe([]);
});

/**
 * Charge config/backup.php avec (ou sans) BACKUP_STORAGE_PATH dans l'environnement, puis remet l'environnement a l'identique.
 *
 * @return array<string, mixed>
 */
function bkConfigWithStoragePath(?string $value): array
{
    $before = [$_ENV['BACKUP_STORAGE_PATH'] ?? null, $_SERVER['BACKUP_STORAGE_PATH'] ?? null];

    if ($value === null) {
        unset($_ENV['BACKUP_STORAGE_PATH'], $_SERVER['BACKUP_STORAGE_PATH']);
    } else {
        $_ENV['BACKUP_STORAGE_PATH'] = $_SERVER['BACKUP_STORAGE_PATH'] = $value;
    }

    try {
        return require config_path('backup.php');
    } finally {
        if ($before[0] === null) {
            unset($_ENV['BACKUP_STORAGE_PATH']);
        } else {
            $_ENV['BACKUP_STORAGE_PATH'] = $before[0];
        }

        if ($before[1] === null) {
            unset($_SERVER['BACKUP_STORAGE_PATH']);
        } else {
            $_SERVER['BACKUP_STORAGE_PATH'] = $before[1];
        }
    }
}

it('prend le dossier a archiver dans BACKUP_STORAGE_PATH', function () {
    expect(bkConfigWithStoragePath('/tmp/essai-sauvegardes/app')['storage_path'])->toBe('/tmp/essai-sauvegardes/app');
});

it('archive storage/app quand BACKUP_STORAGE_PATH est absent', function () {
    expect(bkConfigWithStoragePath(null)['storage_path'])->toBe(storage_path('app'));
});
