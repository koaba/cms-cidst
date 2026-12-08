<?php

use App\Enums\BackupScope;
use App\Enums\BackupStatus;
use App\Models\Backup;
use App\Services\Backup\BackupRestorer;
use App\Services\Backup\BackupService;
use App\Services\Backup\BackupSettings;
use App\Services\Backup\RestoreRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/*
 * Bouton de restauration (Super Admin). L'administration n'ecrit qu'une DEMANDE, dans un fichier d'etat HORS de la base
 * (la restauration remplace la base : une ligne de table serait perdue) ; backup:restore-pending, planifiee, l'execute.
 * Le vrai BackupRestorer est couvert par BackupRestoreTest : ici il est remplace par un mock, sauf pour le test de bout
 * en bout. SQLite + dossiers temporaires. Fonctions globales : prefixe bkq.
 */

/** Restaurateur de bout en bout : la maintenance reelle (fichier "down") est proscrite en test. */
class BkqRestorer extends BackupRestorer
{
    protected function enterMaintenance(): bool
    {
        return true;
    }

    protected function leaveMaintenance(): void {}
}

function bkqSandbox(): string
{
    $root = sys_get_temp_dir().'/bkq-'.uniqid();
    File::ensureDirectoryExists($root.'/src/app');
    file_put_contents($root.'/src/app/image.txt', 'contenu de test');
    file_put_contents($root.'/db.sqlite', 'faux sqlite');

    config([
        'backup.path' => $root.'/out',
        'backup.storage_path' => $root.'/src/app',
        'backup.connection' => 'bkq',
        'database.connections.bkq' => ['driver' => 'sqlite', 'database' => $root.'/db.sqlite'],
    ]);

    return $root;
}

/** Ligne de sauvegarde ; $onDisk cree (ou non) son dossier. */
function bkqBackup(string $directory = '20261208-100000', BackupScope $scope = BackupScope::All, BackupStatus $status = BackupStatus::Done, bool $onDisk = true): Backup
{
    if ($onDisk) {
        File::ensureDirectoryExists(Backup::root().'/'.$directory);
    }

    return Backup::create(['status' => $status, 'scope' => $scope, 'directory' => $directory]);
}

function bkqState(): array
{
    return app(RestoreRequest::class)->state();
}

beforeEach(fn () => $this->bkqRoot = bkqSandbox());
afterEach(fn () => File::deleteDirectory($this->bkqRoot));

// --- Fichier d'etat (service RestoreRequest) -------------------------------------------------------------------------

it('enregistre la demande dans un fichier hors de la base', function () {
    app(RestoreRequest::class)->request(bkqBackup(), 'Marie');

    $state = bkqState();

    expect(is_file(Backup::root().'/restauration.json'))->toBeTrue()
        ->and($state['status'])->toBe(RestoreRequest::PENDING)
        ->and($state['directory'])->toBe('20261208-100000')
        ->and($state['requested_by'])->toBe('Marie')
        ->and($state['requested_at'])->not->toBeNull()
        ->and($state['error'])->toBeNull();
});

it('ne signale aucune demande tant que rien n a ete demande', function () {
    expect(bkqState()['status'])->toBeNull()
        ->and(app(RestoreRequest::class)->isActive())->toBeFalse();
});

it('refuse une seconde demande tant que la premiere est en attente ou en cours', function () {
    $service = app(RestoreRequest::class);
    $backup = bkqBackup();
    $service->request($backup, 'Marie');

    expect(fn () => $service->request($backup, 'Paul'))->toThrow(RuntimeException::class)
        ->and(bkqState()['requested_by'])->toBe('Marie');

    $service->start();

    expect(fn () => $service->request($backup, 'Paul'))->toThrow(RuntimeException::class);
});

it('refuse une sauvegarde partielle, non terminee ou sans dossier', function () {
    $service = app(RestoreRequest::class);

    $refused = [
        'partielle' => bkqBackup('20261208-100001', BackupScope::Database),
        'en echec' => bkqBackup('20261208-100002', BackupScope::All, BackupStatus::Failed),
        'sans dossier' => bkqBackup('20261208-100003', BackupScope::All, BackupStatus::Done, false),
    ];

    foreach ($refused as $backup) {
        expect(fn () => $service->request($backup, 'Marie'))->toThrow(RuntimeException::class);
    }

    expect(bkqState()['status'])->toBeNull();
});

it('ne reserve une demande qu une seule fois', function () {
    $service = app(RestoreRequest::class);
    $service->request(bkqBackup(), 'Marie');

    expect($service->start())->toBeTrue()
        ->and($service->start())->toBeFalse()
        ->and(bkqState()['status'])->toBe(RestoreRequest::RUNNING)
        ->and($service->isActive())->toBeTrue();
});

it('enregistre la fin d une restauration avec le dossier de securite', function () {
    $service = app(RestoreRequest::class);
    $service->request(bkqBackup(), 'Marie');
    $service->start();
    $service->finish('20261208-110000');

    $state = bkqState();

    expect($state['status'])->toBe(RestoreRequest::DONE)
        ->and($state['safety'])->toBe('20261208-110000')
        ->and($state['finished_at'])->not->toBeNull()
        ->and($service->isActive())->toBeFalse();
});

it('cloture en echec une restauration restee en cours apres le delai', function () {
    $service = app(RestoreRequest::class);
    $service->request(bkqBackup(), 'Marie');
    $service->start();

    $service->expireStale();
    expect(bkqState()['status'])->toBe(RestoreRequest::RUNNING);

    $this->travelTo(now()->addSeconds(2 * (int) config('backup.timeout') + 601));
    $service->expireStale();

    expect(bkqState()['status'])->toBe(RestoreRequest::FAILED)
        ->and(bkqState()['error'])->not->toBeNull()
        ->and($service->isActive())->toBeFalse();
});

it('accepte une nouvelle demande apres un echec ou une restauration terminee', function () {
    $service = app(RestoreRequest::class);
    $backup = bkqBackup();

    $service->request($backup, 'Marie');
    $service->start();
    $service->fail('boom');
    $service->request($backup, 'Paul');

    expect(bkqState()['status'])->toBe(RestoreRequest::PENDING)
        ->and(bkqState()['requested_by'])->toBe('Paul')
        ->and(bkqState()['error'])->toBeNull();
});

// --- Page d'administration -------------------------------------------------------------------------------------------

it('reserve la demande de restauration au Super Admin', function () {
    $backup = bkqBackup();

    $this->post(route('admin.backups.restore', $backup), ['confirmation' => 'RESTAURER'])->assertRedirect(route('login'));
    $this->actingAs(publicationUser())->post(route('admin.backups.restore', $backup), ['confirmation' => 'RESTAURER'])->assertForbidden();

    expect(bkqState()['status'])->toBeNull();
});

it('enregistre la demande avec le mot de confirmation, sans rien restaurer dans la requete', function () {
    $this->mock(BackupRestorer::class, fn ($mock) => $mock->shouldNotReceive('restore'));
    $admin = adminUser();
    $backup = bkqBackup();

    $this->actingAs($admin)->post(route('admin.backups.restore', $backup), ['confirmation' => 'RESTAURER'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(bkqState()['status'])->toBe(RestoreRequest::PENDING)
        ->and(bkqState()['directory'])->toBe('20261208-100000')
        ->and(bkqState()['requested_by'])->toBe($admin->name);
});

it('refuse la demande sans le mot de confirmation exact', function () {
    $backup = bkqBackup();

    foreach ([null, '', 'restaurer', 'OUI'] as $word) {
        $this->actingAs(adminUser())->post(route('admin.backups.restore', $backup), ['confirmation' => $word])->assertSessionHas('error');
    }

    expect(bkqState()['status'])->toBeNull();
});

it('refuse la demande quand une sauvegarde est en attente ou en cours', function () {
    $backup = bkqBackup();
    Backup::create(['status' => BackupStatus::Running, 'scope' => BackupScope::All]);

    $this->actingAs(adminUser())->post(route('admin.backups.restore', $backup), ['confirmation' => 'RESTAURER'])->assertSessionHas('error');

    expect(bkqState()['status'])->toBeNull();
});

it('refuse la demande pour une sauvegarde partielle', function () {
    $backup = bkqBackup('20261208-100001', BackupScope::Files);

    $this->actingAs(adminUser())->post(route('admin.backups.restore', $backup), ['confirmation' => 'RESTAURER'])->assertSessionHas('error');

    expect(bkqState()['status'])->toBeNull();
});

it('propose Restaurer seulement pour les sauvegardes completes et terminees', function () {
    bkqBackup('20261208-100000');
    bkqBackup('20261208-100100', BackupScope::Database);
    bkqBackup('20261208-100200', BackupScope::All, BackupStatus::Failed);

    $html = $this->actingAs(adminUser())->get(route('admin.backups.index'))->assertOk()->getContent();

    expect(substr_count($html, 'Restaurer cette sauvegarde'))->toBe(1);
});

it('affiche la demande en attente et bloque les boutons', function () {
    app(RestoreRequest::class)->request(bkqBackup(), 'Marie');

    $html = $this->actingAs(adminUser())->get(route('admin.backups.index'))
        ->assertOk()
        ->assertSee('Restauration demand')
        ->assertSee('20261208-100000')
        ->assertSee('Marie')
        ->getContent();

    expect(substr_count($html, 'Restaurer cette sauvegarde'))->toBe(0);
});

it('affiche le resultat de la derniere restauration apres la remise en service', function () {
    $service = app(RestoreRequest::class);
    $service->request(bkqBackup(), 'Marie');
    $service->start();
    $service->finish('20261208-110000');

    $this->actingAs(adminUser())->get(route('admin.backups.index'))
        ->assertOk()
        ->assertSee('20261208-100000')
        ->assertSee('20261208-110000');
});

it('affiche l echec de la derniere restauration', function () {
    $service = app(RestoreRequest::class);
    $service->request(bkqBackup(), 'Marie');
    $service->start();
    $service->fail('mysql a echoue : boom');

    $this->actingAs(adminUser())->get(route('admin.backups.index'))
        ->assertOk()
        ->assertSee('mysql a echoue : boom');
});

// --- Verrou commun avec les sauvegardes ------------------------------------------------------------------------------

it('refuse une nouvelle sauvegarde pendant une restauration demandee', function () {
    app(RestoreRequest::class)->request(bkqBackup(), 'Marie');

    $this->actingAs(adminUser())->post(route('admin.backups.store'))->assertSessionHas('error');

    expect(Backup::pending()->count())->toBe(0);
});

it('backup:process ne traite aucune sauvegarde pendant une restauration demandee', function () {
    app(RestoreRequest::class)->request(bkqBackup(), 'Marie');
    $stray = Backup::create(['status' => BackupStatus::Pending, 'scope' => BackupScope::Database]);

    $this->artisan('backup:process')->assertSuccessful();

    expect($stray->refresh()->status)->toBe(BackupStatus::Pending);
});

it('backup:auto ne demande rien pendant une restauration demandee', function () {
    app(BackupSettings::class)->update(['auto' => 1, 'frequency' => 'daily', 'hour' => 2]);
    app(RestoreRequest::class)->request(bkqBackup(), 'Marie');
    Carbon::setTestNow(Carbon::parse('2026-12-08 10:00', config('app.timezone')));

    $this->artisan('backup:auto')->assertSuccessful();

    expect(Backup::pending()->count())->toBe(0);

    Carbon::setTestNow();
});

// --- Commande planifiee backup:restore-pending -----------------------------------------------------------------------

it('planifie le traitement des demandes de restauration chaque minute', function () {
    expect(scheduledCron('backup:restore-pending'))->toBe('* * * * *');
});

it('backup:restore-pending ne fait rien sans demande', function () {
    $this->mock(BackupRestorer::class, fn ($mock) => $mock->shouldNotReceive('restore'));

    $this->artisan('backup:restore-pending')->assertSuccessful();

    expect(bkqState()['status'])->toBeNull();
});

it('backup:restore-pending execute la demande puis la marque terminee', function () {
    $source = bkqBackup();
    $safety = Backup::create(['status' => BackupStatus::Done, 'scope' => BackupScope::All, 'directory' => '20261208-110000']);
    app(RestoreRequest::class)->request($source, 'Marie');

    $this->mock(BackupRestorer::class, fn ($mock) => $mock->shouldReceive('restore')
        ->once()
        ->withArgs(fn (Backup $backup) => $backup->is($source))
        ->andReturn($safety));

    $this->artisan('backup:restore-pending')->assertSuccessful();

    expect(bkqState()['status'])->toBe(RestoreRequest::DONE)
        ->and(bkqState()['safety'])->toBe('20261208-110000');
});

it('backup:restore-pending enregistre l echec avec son message', function () {
    app(RestoreRequest::class)->request(bkqBackup(), 'Marie');

    $this->mock(BackupRestorer::class, fn ($mock) => $mock->shouldReceive('restore')->once()->andThrow(new RuntimeException('verification impossible : boom')));

    $this->artisan('backup:restore-pending')->assertFailed();

    expect(bkqState()['status'])->toBe(RestoreRequest::FAILED)
        ->and(bkqState()['error'])->toContain('verification impossible : boom');
});

it('backup:restore-pending ne relance pas une restauration deja en cours', function () {
    $service = app(RestoreRequest::class);
    $service->request(bkqBackup(), 'Marie');
    $service->start();

    $this->mock(BackupRestorer::class, fn ($mock) => $mock->shouldNotReceive('restore'));

    $this->artisan('backup:restore-pending')->assertSuccessful();

    expect(bkqState()['status'])->toBe(RestoreRequest::RUNNING);
});

it('backup:restore-pending echoue proprement si la sauvegarde demandee n existe plus', function () {
    $source = bkqBackup();
    app(RestoreRequest::class)->request($source, 'Marie');
    $source->delete();

    $this->mock(BackupRestorer::class, fn ($mock) => $mock->shouldNotReceive('restore'));

    $this->artisan('backup:restore-pending')->assertFailed();

    expect(bkqState()['status'])->toBe(RestoreRequest::FAILED)
        ->and(bkqState()['error'])->toContain('20261208-100000');
});

it('traite une demande de bout en bout et garde le resultat hors de la base', function () {
    app()->instance(BackupRestorer::class, new BkqRestorer(app(BackupService::class)));

    $source = Backup::create(['status' => BackupStatus::Pending, 'scope' => BackupScope::All]);
    $this->artisan('backup:process')->assertSuccessful();
    $source->refresh();
    expect($source->status)->toBe(BackupStatus::Done);

    // Le dossier de la sauvegarde de securite est nomme a la seconde : avancer l'horloge.
    $this->travelTo(now()->addHour());

    app(RestoreRequest::class)->request($source, 'Marie');
    $this->artisan('backup:restore-pending')->assertSuccessful();

    $state = bkqState();

    expect($state['status'])->toBe(RestoreRequest::DONE)
        ->and($state['safety'])->toMatch(Backup::DIRECTORY_PATTERN)
        ->and($state['safety'])->not->toBe($source->directory)
        ->and(is_dir(Backup::root().'/'.$state['safety']))->toBeTrue()
        ->and(is_file(Backup::root().'/restauration.json'))->toBeTrue();
});
