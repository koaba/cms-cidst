<?php

use App\Services\Environment\EnvironmentProbe;

function probeWithDisabled(array $disabled): ?array
{
    try {
        $probe = new class($disabled) extends EnvironmentProbe
        {
            public function __construct(private array $fakeDisabled) {}

            protected function disabledFunctions(): array
            {
                return $this->fakeDisabled;
            }
        };

        return $probe->collect();
    } catch (Throwable) {
        return null;
    }
}

it('ne lance pas pdftoppm quand proc_open est desactive', function () {
    $collected = probeWithDisabled(['proc_open']);

    expect($collected)->not->toBeNull()
        ->and($collected['pdftoppm'])->toBeFalse()
        ->and($collected['disabled_functions'])->toBe(['proc_open']);
});

it('renvoie la version reelle de PHP et un booleen pour WebP', function () {
    $collected = (new EnvironmentProbe)->collect();

    expect($collected['php_version'])->toBe(PHP_VERSION)
        ->and($collected['gd_webp'])->toBeBool();
});

it('expose APP_URL et APP_ENV de la configuration', function () {
    $collected = (new EnvironmentProbe)->collect();

    expect($collected)
        ->toHaveKey('app_url', (string) config('app.url'))
        ->toHaveKey('app_env', (string) config('app.env'));
});

it('ne lance pas Ghostscript quand proc_open est desactive', function () {
    $collected = probeWithDisabled(['proc_open']);

    expect($collected)->not->toBeNull()
        ->and($collected['ghostscript'])->toBeFalse();
});

it('expose la limite d\'envoi des PDF de la configuration', function () {
    config(['media.max_pdf_upload_kb' => 12345]);

    $collected = probeWithDisabled([]);

    expect($collected)->not->toBeNull()
        ->and($collected['pdf_max_upload_kb'])->toBe(12345);
});

it('ne lance pas mysqldump quand proc_open est desactive', function () {
    config(['backup.connection' => 'bkmy', 'database.connections.bkmy' => ['driver' => 'mysql']]);

    $collected = probeWithDisabled(['proc_open']);

    expect($collected)->not->toBeNull()
        ->and($collected['backup_mysqldump_required'])->toBeTrue()
        ->and($collected['backup_mysqldump'])->toBeFalse();
});

it('ne reclame pas mysqldump pour une base SQLite', function () {
    config(['backup.connection' => 'bkdb', 'database.connections.bkdb' => ['driver' => 'sqlite', 'database' => ':memory:']]);

    $collected = probeWithDisabled([]);

    expect($collected)->not->toBeNull()
        ->and($collected['backup_mysqldump_required'])->toBeFalse()
        ->and($collected['backup_mysqldump'])->toBeFalse();
});

it('detecte un mysqldump introuvable au chemin configure', function () {
    config([
        'backup.connection' => 'bkmy',
        'database.connections.bkmy' => ['driver' => 'mysql'],
        'backup.mysqldump_binary' => '/introuvable/mysqldump',
    ]);

    $collected = probeWithDisabled([]);

    expect($collected)->not->toBeNull()->and($collected['backup_mysqldump'])->toBeFalse();
});

it('ne lance pas le client mysql quand proc_open est desactive', function () {
    config(['backup.connection' => 'bkmy', 'database.connections.bkmy' => ['driver' => 'mysql']]);

    $collected = probeWithDisabled(['proc_open']);

    expect($collected)->not->toBeNull()->and($collected['backup_mysql'])->toBeFalse();
});

it('ne lance pas le client mysql pour une base SQLite', function () {
    // Un binaire qui REUSSIRAIT (php --version) : seul le fait de ne pas le lancer donne faux.
    config(['backup.connection' => 'bkdb', 'database.connections.bkdb' => ['driver' => 'sqlite', 'database' => ':memory:'], 'backup.mysql_binary' => PHP_BINARY]);

    $collected = probeWithDisabled([]);

    expect($collected)->not->toBeNull()->and($collected['backup_mysql'])->toBeFalse();
});

it('detecte un client mysql introuvable au chemin configure', function () {
    config([
        'backup.connection' => 'bkmy',
        'database.connections.bkmy' => ['driver' => 'mysql'],
        'backup.mysql_binary' => '/introuvable/mysql',
    ]);

    $collected = probeWithDisabled([]);

    expect($collected)->not->toBeNull()->and($collected['backup_mysql'])->toBeFalse();
});

it('detecte un client mysql disponible au chemin configure', function () {
    config([
        'backup.connection' => 'bkmy',
        'database.connections.bkmy' => ['driver' => 'mysql'],
        'backup.mysql_binary' => PHP_BINARY,
    ]);

    $collected = probeWithDisabled([]);

    expect($collected)->not->toBeNull()->and($collected['backup_mysql'])->toBeTrue();
});
