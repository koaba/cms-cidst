<?php

use App\Enums\BackupScope;
use App\Enums\BackupStatus;
use App\Models\Backup;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

it('protege les reglages, les options de sauvegarde et la restauration', function (string $name, string $level) {
    expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('confirm.delete')
        ->and(config('protection.routes')[$name])->toBe($level);
})->with([
    ['admin.settings.update', 'changement-code'],
    ['admin.settings.colors.reset', 'suppression'],
    ['admin.backups.settings', 'suppression'],
    ['admin.backups.restore', 'toujours'],
]);

it('demande le code une fois par session pour les reglages', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    $put = fn (array $data) => $this->actingAs($admin)->put(route('admin.settings.update'), $data);

    $put(['hero_title' => 'Refuse'])->assertSessionHasErrors('delete_code');
    expect(session()->getOldInput('hero_title'))->toBe('Refuse');

    $put(['hero_title' => 'Un', 'delete_code' => '4242'])->assertSessionHasNoErrors();
    $put(['hero_title' => 'Deux'])->assertSessionHasNoErrors();
});

it('redemande toujours le code actuel pour le changer', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    $put = fn (array $data) => $this->actingAs($admin)->put(route('admin.settings.update'), ['hero_title' => 'Titre', ...$data]);

    $put(['delete_code' => '4242'])->assertSessionHasNoErrors();
    $put(['new_delete_code' => 'nouveau-code'])->assertSessionHasErrors('delete_code');

    expect(Hash::check('4242', SiteSetting::current()->fresh()->delete_code_hash))->toBeTrue()
        ->and(session()->getOldInput())->not->toHaveKey('new_delete_code');

    $put(['new_delete_code' => 'nouveau-code', 'delete_code' => '4242'])->assertSessionHasNoErrors();
    expect(Hash::check('nouveau-code', SiteSetting::current()->fresh()->delete_code_hash))->toBeTrue();
});

it('redemande le code a chaque restauration', function () {
    setDeleteCode('4242');
    $admin = adminUser();
    session()->put('delete_code_confirmed', SiteSetting::current()->delete_code_hash);
    $backup = Backup::create(['directory' => '20261217-100000', 'scope' => BackupScope::All, 'status' => BackupStatus::Done]);

    $this->actingAs($admin)->post(route('admin.backups.restore', $backup), ['confirmation' => 'RESTAURER'])
        ->assertSessionHasErrors('delete_code');
});

it('affiche la demande de code sur les pages protegees', function (string $route) {
    setDeleteCode('4242');

    $this->actingAs(adminUser())->get(route($route))->assertOk()->assertSee('data-code-guard', false);
})->with(['admin.settings.edit', 'admin.backups.index']);
