<?php

use Symfony\Component\Finder\Finder;

arch('les modeles et les services ignorent la couche HTTP')
    ->expect(['App\Models', 'App\Services'])
    ->not->toUse('App\Http');

arch('aucun appel de debogage dans le code')
    ->expect(['dd', 'dump', 'var_dump', 'ray'])
    ->not->toBeUsed();

arch('App\Enums ne contient que des enums')
    ->expect('App\Enums')
    ->toBeEnums();

beforeEach(function () {
    $this->phpFilesIn = fn (string ...$directories): array => iterator_to_array(
        (new Finder)->files()->name('*.php')->in(array_map(fn (string $directory) => dirname(__DIR__, 2).'/'.$directory, $directories)),
        false,
    );
});

it('garde la validation dans des FormRequest (dette figee)', function () {
    $debt = [
        'Admin/BackupController.php',
        'Admin/CategoryController.php',
        'Admin/MediaController.php',
        'Admin/PdfDocumentController.php',
        'Admin/SliderController.php',
        'Auth/ConfirmablePasswordController.php',
        'Auth/NewPasswordController.php',
        'Auth/PasswordResetLinkController.php',
        'SearchController.php',
    ];

    $found = [];
    foreach (($this->phpFilesIn)('app/Http/Controllers') as $file) {
        if (preg_match('/->validate\(|Validator::make/', $file->getContents())) {
            $found[] = str_replace('\\', '/', $file->getRelativePathname());
        }
    }
    sort($found);

    expect($found)->toBe($debt);
});

it('declare les roles uniquement via App\Enums\UserRole', function () {
    $found = [];
    foreach (($this->phpFilesIn)('app', 'routes') as $file) {
        if ($file->getFilename() !== 'UserRole.php'
            && preg_match('/(hasRole|assignRole|syncRoles|removeRole)\(\s*[\'"]|[\'"]role:/', $file->getContents())) {
            $found[] = $file->getFilename();
        }
    }

    expect($found)->toBe([]);
});

it('ne supprime jamais des medias en masse (deleting ne serait pas declenche)', function () {
    $found = [];
    foreach (($this->phpFilesIn)('app') as $file) {
        if (preg_match('/Media::(query\(\)|where\w*\(|whereKey\()[^;]*->delete\(\)/', $file->getContents())) {
            $found[] = $file->getFilename();
        }
    }

    expect($found)->toBe([]);
});
