<?php

use App\Enums\BackupScope;
use App\Enums\BackupStatus;
use App\Models\Backup;
use Illuminate\Support\Facades\Route;

function ctlBackup(): Backup
{
    return Backup::create(['status' => BackupStatus::Done, 'scope' => BackupScope::All, 'directory' => '20261218-100000']);
}

it('telecharge en POST avec le code a chaque fois', function () {
    $route = Route::getRoutes()->getByName('admin.backups.download');

    expect($route->methods())->toBe(['POST'])
        ->and($route->gatherMiddleware())->toContain('confirm.delete')
        ->and(config('protection.routes')['admin.backups.download'])->toBe('toujours');
});

it('refuse le telechargement sans code', function () {
    setDeleteCode('4242');

    $this->actingAs(adminUser())->post(route('admin.backups.download', [ctlBackup(), 'database']))
        ->assertRedirect()
        ->assertSessionHasErrors('delete_code');
});

it('propose le code sur les boutons de telechargement', function () {
    setDeleteCode('4242');
    ctlBackup();

    $this->actingAs(adminUser())->get(route('admin.backups.index'))->assertOk()
        ->assertSee('data-download="1"', false);
});
