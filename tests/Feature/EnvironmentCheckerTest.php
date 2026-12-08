<?php

use App\Services\Environment\EnvironmentChecker;

function envProbe(array $overrides = []): array
{
    return array_merge([
        'php_version' => '8.3.30',
        'extensions' => ['curl', 'dom', 'fileinfo', 'filter', 'hash', 'iconv', 'json', 'libxml', 'openssl', 'pcre', 'phar', 'session', 'simplexml', 'tokenizer', 'xml', 'xmlwriter', 'zlib', 'gd', 'pdo_mysql'],
        'gd_webp' => true,
        'disabled_functions' => [],
        'memory_limit' => '256M',
        'max_execution_time' => 60,
        'writable' => ['storage' => true, 'bootstrap/cache' => true],
        'database_ok' => true,
        'pdftoppm' => true,
        'imagick' => false,
    ], $overrides);
}

function envLevels(array $overrides = []): ?array
{
    try {
        $checker = new EnvironmentChecker(envProbe($overrides));

        return collect($checker->check())->pluck('level', 'code')->all();
    } catch (Throwable) {
        return null;
    }
}

it('ne signale rien pour un environnement conforme', function () {
    $levels = envLevels();

    expect($levels)->not->toBeNull()
        ->and(array_unique(array_values($levels)))->toBe(['ok']);
});

it('refuse une version de PHP trop ancienne', function () {
    expect(envLevels(['php_version' => '8.2.0']))->toHaveKey('php_version', 'error');
});

it('refuse GD sans WebP', function () {
    expect(envLevels(['gd_webp' => false]))->toHaveKey('gd_webp', 'error');
});

it('refuse une extension requise manquante', function () {
    expect(envLevels(['extensions' => ['curl']]))->toHaveKey('extensions', 'error');
});

it('refuse un dossier non inscriptible', function () {
    expect(envLevels(['writable' => ['storage' => false, 'bootstrap/cache' => true]]))->toHaveKey('writable', 'error');
});

it('refuse une base inaccessible', function () {
    expect(envLevels(['database_ok' => false]))->toHaveKey('database', 'error');
});

it('avertit quand proc_open est desactive', function () {
    expect(envLevels(['disabled_functions' => ['proc_open']]))->toHaveKey('proc_open', 'warning');
});

it('avertit quand ni pdftoppm ni Imagick ne sont disponibles', function () {
    expect(envLevels(['pdftoppm' => false, 'imagick' => false]))->toHaveKey('pdf_thumbnail', 'warning');
});

it('accepte Imagick seul pour les miniatures PDF', function () {
    expect(envLevels(['pdftoppm' => false, 'imagick' => true]))->toHaveKey('pdf_thumbnail', 'ok');
});

it('avertit quand memory_limit est inferieure a 128M', function () {
    expect(envLevels(['memory_limit' => '64M']))->toHaveKey('memory_limit', 'warning');
});

it('accepte une memory_limit illimitee', function () {
    expect(envLevels(['memory_limit' => '-1']))->toHaveKey('memory_limit', 'ok');
});

it('avertit quand max_execution_time est inferieur a 30 s', function () {
    expect(envLevels(['max_execution_time' => 10]))->toHaveKey('max_execution_time', 'warning');
});

it('accepte pdo_sqlite comme seul pilote de base de donnees', function () {
    $base = envProbe()['extensions'];
    $sansMysql = array_values(array_diff($base, ['pdo_mysql'])) + [999 => 'pdo_sqlite'];

    expect(envLevels(['extensions' => $sansMysql]))->toHaveKey('extensions', 'ok');
});

it('refuse l\'absence de tout pilote de base de donnees', function () {
    $base = envProbe()['extensions'];
    $sansPilote = array_values(array_diff($base, ['pdo_mysql', 'pdo_sqlite']));

    expect(envLevels(['extensions' => $sansPilote]))->toHaveKey('extensions', 'error');
});

it('accepte max_execution_time a 0 (illimite)', function () {
    expect(envLevels(['max_execution_time' => 0]))->toHaveKey('max_execution_time', 'ok');
});

it('accepte max_execution_time a exactement 30 s', function () {
    expect(envLevels(['max_execution_time' => 30]))->toHaveKey('max_execution_time', 'ok');
});

it('accepte PHP exactement a la version minimale', function () {
    expect(envLevels(['php_version' => '8.3.0']))->toHaveKey('php_version', 'ok');
});

it('accepte une memory_limit de exactement 128M', function () {
    expect(envLevels(['memory_limit' => '128M']))->toHaveKey('memory_limit', 'ok');
});

it('accepte une APP_URL correcte en production', function () {
    expect(envLevels(['app_env' => 'production', 'app_url' => 'https://www.exemple.mg']))->toHaveKey('app_url', 'ok');
});

it('ne controle pas APP_URL hors production', function () {
    expect(envLevels(['app_env' => 'local', 'app_url' => 'http://laravel-academy.test']))->toHaveKey('app_url', 'ok');
});

it('avertit quand APP_URL est inadaptee en production', function (string $url) {
    expect(envLevels(['app_env' => 'production', 'app_url' => $url]))->toHaveKey('app_url', 'warning');
})->with([
    'vide' => '',
    'http' => 'http://www.exemple.mg',
    'localhost' => 'https://localhost',
    'test' => 'https://laravel-academy.test',
    'ip' => 'https://192.168.1.10',
    'local' => 'https://site.local',
    'sous-domaine localhost' => 'https://app.localhost',
]);

it('signale la compression des PDF desactivee sans la juger', function () {
    expect(envLevels(['pdf_compression' => false, 'ghostscript' => false]))->toHaveKey('pdf_compression', 'ok');
});

it('avertit quand la compression des PDF est activee sans Ghostscript', function () {
    expect(envLevels(['pdf_compression' => true, 'ghostscript' => false]))->toHaveKey('pdf_compression', 'warning');
});

it('accepte la compression des PDF activee avec Ghostscript', function () {
    expect(envLevels(['pdf_compression' => true, 'ghostscript' => true]))->toHaveKey('pdf_compression', 'ok');
});

it('avertit quand des PDF attendent leur compression depuis trop longtemps', function () {
    expect(envLevels(['pdf_compression' => true, 'ghostscript' => true, 'pdf_pending_stuck' => 2]))->toHaveKey('pdf_compression', 'warning');
});

it('accepte la compression des PDF quand aucun PDF n attend', function () {
    expect(envLevels(['pdf_compression' => true, 'ghostscript' => true, 'pdf_pending_stuck' => 0]))->toHaveKey('pdf_compression', 'ok');
});

it('ne signale rien quand la limite d\'envoi des PDF n\'est pas mesuree', function () {
    expect(envLevels())->toHaveKey('pdf_upload_limits', 'ok');
});

it('avertit quand upload_max_filesize est inferieur a la limite des PDF', function () {
    expect(envLevels(['pdf_max_upload_kb' => 20480, 'upload_max_filesize' => '8M', 'post_max_size' => '32M']))
        ->toHaveKey('pdf_upload_limits', 'warning');
});

it('avertit quand post_max_size est inferieur a la limite des PDF', function () {
    expect(envLevels(['pdf_max_upload_kb' => 20480, 'upload_max_filesize' => '32M', 'post_max_size' => '10M']))
        ->toHaveKey('pdf_upload_limits', 'warning');
});

it('accepte des limites PHP exactement egales a la limite des PDF', function () {
    expect(envLevels(['pdf_max_upload_kb' => 20480, 'upload_max_filesize' => '20M', 'post_max_size' => '20M']))
        ->toHaveKey('pdf_upload_limits', 'ok');
});

it('accepte un upload_max_filesize illimite et un post_max_size a 0', function () {
    expect(envLevels(['pdf_max_upload_kb' => 20480, 'upload_max_filesize' => '-1', 'post_max_size' => '0']))
        ->toHaveKey('pdf_upload_limits', 'ok');
});

it('ne juge pas mysqldump quand la base sauvegardee n\'est pas MySQL', function () {
    expect(envLevels(['backup_mysqldump_required' => false, 'backup_mysqldump' => false]))->toHaveKey('backup_mysqldump', 'ok');
});

it('avertit quand mysqldump est introuvable alors que la base est MySQL', function () {
    expect(envLevels(['backup_mysqldump_required' => true, 'backup_mysqldump' => false]))->toHaveKey('backup_mysqldump', 'warning');
});

it('accepte mysqldump disponible pour une base MySQL', function () {
    expect(envLevels(['backup_mysqldump_required' => true, 'backup_mysqldump' => true]))->toHaveKey('backup_mysqldump', 'ok');
});

it('ne juge pas le client mysql quand la base sauvegardee n\'est pas MySQL', function () {
    expect(envLevels(['backup_mysqldump_required' => false, 'backup_mysql' => false]))->toHaveKey('backup_mysql', 'ok');
});

it('avertit quand le client mysql est introuvable alors que la base est MySQL', function () {
    expect(envLevels(['backup_mysqldump_required' => true, 'backup_mysqldump' => true, 'backup_mysql' => false]))->toHaveKey('backup_mysql', 'warning');
});

it('accepte le client mysql disponible pour une base MySQL', function () {
    expect(envLevels(['backup_mysqldump_required' => true, 'backup_mysqldump' => true, 'backup_mysql' => true]))->toHaveKey('backup_mysql', 'ok');
});
